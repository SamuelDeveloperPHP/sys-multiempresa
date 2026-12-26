// resources/js/offline/repositories/defeitos3dRepo.js
// -----------------------------------------------------------------------------
// Defeitos 3D no app de campo (offline-first).
//
//   - O modelo 3D (GLB) e o nome das peças ficam no IndexedDB (modelos_3d), para
//     o motorista tocar a peça sem rede. Só baixa de novo quando o hash muda.
//   - O defeito é gravado primeiro no aparelho (defeitos_3d) e entra na fila
//     (sync_queue) com um client_uuid; o servidor deduplica por ele, então o
//     reenvio (manual ou em segundo plano) nunca duplica o defeito.
// -----------------------------------------------------------------------------

import db, { activeScope, getMeta } from '../db';
import apiClient from '../api/client';
import { allows, permissionKey, requireLocalAction } from '../modulePermissions';
import { registerBackgroundSync } from '../syncQueue';
import { importarChave } from '../../Components/Frota/arquivo3d.js';

const SLUG = 'frota.defeitos-3d';

export const TIPOS = ['Amassado', 'Trinca', 'Quebrado', 'Vazamento', 'Desgaste', 'Ruído', 'Elétrico', 'Folga', 'Outro'];

export async function pode(ability) {
    return allows(await getMeta(permissionKey), SLUG, ability);
}

// UUID v4. crypto.randomUUID só existe em HTTPS/localhost; getRandomValues existe sempre.
export function novoUuid() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

// -----------------------------------------------------------------------------
// Modelo 3D guardado no aparelho
// -----------------------------------------------------------------------------
export async function modeloLocal(id) {
    return id ? (await db.modelos_3d.get(Number(id))) ?? null : null;
}

/** Baixa (ou confere) o modelo 3D e o nome das peças. Lança se não houver rede. */
export async function baixarModelo(id) {
    if (!id) return null;
    const scope = activeScope;
    const { data } = await apiClient.get(`/defeitos-3d/modelos/${Number(id)}`);
    const meta = data?.modelo;
    if (!meta?.id) return null;

    const atual = await db.modelos_3d.get(meta.id);
    let arquivo = atual && atual.hash === meta.hash ? atual.arquivo : null;
    if (!arquivo) {
        const resp = await apiClient.get(meta.arquivo, { responseType: 'arraybuffer', timeout: 180000 });
        arquivo = resp.data;
    }
    // Modelo protegido: o arquivo fica cifrado no aparelho e a chave entra como CryptoKey,
    // que abre o modelo sem rede mas não pode ser lida de volta.
    const chave = meta.chave ? await importarChave(meta.chave) : null;
    if (scope !== activeScope) throw new Error('Usuário ou empresa mudou durante o download.');

    const registro = {
        id: meta.id,
        nome: meta.nome,
        hash: meta.hash,
        tamanho_bytes: arquivo.byteLength,
        // O PHP manda [] quando não há nome nenhum.
        pecas: Array.isArray(data.pecas) ? {} : (data.pecas || {}),
        arquivo,
        chave,
        baixado_em: new Date().toISOString(),
    };
    await db.modelos_3d.put(registro);
    return registro;
}

/**
 * Baixa os modelos usados pelos veículos guardados no aparelho (etapa do botão
 * Sincronizar), para o registro funcionar sem rede. Apaga os que nenhum veículo usa.
 */
export async function baixarModelosDosVeiculos() {
    if (!(await pode('create'))) return 0;
    const usados = new Set((await db.veiculos.toArray()).map((v) => Number(v.modelo_3d_id)).filter(Boolean));
    let baixados = 0;
    for (const id of usados) {
        try {
            await baixarModelo(id);
            baixados++;
        } catch (e) {
            console.warn('[defeitos3d] modelo', id, e?.message);
        }
    }
    const guardados = await db.modelos_3d.toCollection().primaryKeys();
    await db.modelos_3d.bulkDelete(guardados.filter((id) => !usados.has(Number(id))));
    return baixados;
}

// -----------------------------------------------------------------------------
// Defeitos do veículo
// -----------------------------------------------------------------------------
const quando = (r) => Date.parse(r.registrado_em || r.created_at || 0) || 0;

/** Lê do aparelho: os do servidor e os registrados aqui ainda não enviados. */
export async function listarDoVeiculo(veiculoId) {
    const rows = await db.defeitos_3d.where('veiculo_id').equals(Number(veiculoId)).toArray();
    return rows.sort((a, b) => quando(b) - quando(a));
}

/** Atualiza a cópia do aparelho com os defeitos do veículo no servidor. */
export async function syncDoVeiculo(veiculoId) {
    if (!(await pode('list'))) return 0;
    const vid = Number(veiculoId);
    const { data } = await apiClient.get(`/veiculos/${vid}/defeitos-3d`);
    const rows = (data?.data || []).map((r) => ({ ...r, veiculo_id: Number(r.veiculo_id), _sync_status: 'synced', _local_id: null }));
    const doServidor = new Set(rows.map((r) => r.client_uuid).filter(Boolean));

    await db.transaction('rw', db.defeitos_3d, async () => {
        // Troca só os já sincronizados; os pendentes do aparelho ficam.
        await db.defeitos_3d.where('veiculo_id').equals(vid).and((r) => r._sync_status === 'synced').delete();
        if (rows.length) await db.defeitos_3d.bulkPut(rows);
        // Pendente com client_uuid que o servidor já tem: já foi recebido (cópia fantasma).
        if (doServidor.size) {
            const fantasmas = await db.defeitos_3d.where('veiculo_id').equals(vid)
                .and((r) => r._sync_status !== 'synced' && doServidor.has(r.client_uuid))
                .primaryKeys();
            await db.defeitos_3d.bulkDelete(fantasmas);
        }
    });
    return rows.length;
}

/**
 * Registra o defeito no aparelho e põe na fila de envio.
 * dados: veiculo_id, modelo_3d_id, tipo, descricao, parte_nome, peca, componente,
 *        ponto_modelo, ponto_local, latitude, longitude, precisao_m, geo_erro
 */
export async function registrar(dados) {
    await requireLocalAction('defeitos_3d', 'create');
    const id = novoUuid();
    const agora = new Date().toISOString();
    const payload = {
        client_uuid: id,
        veiculo_id: Number(dados.veiculo_id),
        modelo_3d_id: dados.modelo_3d_id ? Number(dados.modelo_3d_id) : null,
        tipo: dados.tipo,
        descricao: dados.descricao,
        parte_nome: dados.parte_nome || null,
        componente: dados.componente || null,
        ponto_modelo: dados.ponto_modelo || null,
        ponto_local: dados.ponto_local || null,
        latitude: dados.latitude ?? null,
        longitude: dados.longitude ?? null,
        precisao_m: dados.precisao_m ?? null,
        geo_erro: dados.geo_erro || null,
        registrado_em: agora,
    };
    const registro = {
        ...payload,
        id,
        _local_id: id,
        peca: dados.peca || null,
        status: 'aberto',
        meu: true,
        tem_manutencao: false,
        _sync_status: 'pending_create',
        created_at: agora,
    };

    await db.transaction('rw', db.defeitos_3d, db.sync_queue, async () => {
        await db.defeitos_3d.add(registro);
        await db.sync_queue.add({
            table: 'defeitos_3d', op: 'create', payload, endpoint: '/defeitos-3d',
            local_id: id, server_id: null, attempts: 0, last_error: null,
            status: 'pending', created_at: agora, updated_at: agora,
        });
    });
    registerBackgroundSync();
    return registro;
}

export default {
    TIPOS, pode, novoUuid, modeloLocal, baixarModelo, baixarModelosDosVeiculos,
    listarDoVeiculo, syncDoVeiculo, registrar,
};
