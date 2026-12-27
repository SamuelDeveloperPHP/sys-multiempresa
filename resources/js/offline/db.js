// resources/js/offline/db.js
// -----------------------------------------------------------------------------
// Banco offline (IndexedDB via Dexie) do módulo Mobile.
// Cada tabela "transacional" possui campos extras de controle:
//   _sync_status: 'synced' | 'pending_create' | 'pending_update' | 'pending_delete'
//   _local_id   : UUID temporário enquanto o registro ainda não tem ID do servidor
//   _updated_at : timestamp local da última edição (para conflict resolution)
// -----------------------------------------------------------------------------

import Dexie from 'dexie';

function database(name) {
    const db = new Dexie(name);
    // ---------- v1: schema inicial ----------
    db.version(1).stores({
        // ===== Catálogos (read-only do servidor, atualizados via syncFromServer) =====
        veiculos:       'id, prefixo, placa, obra_id, [obra_id+prefixo]',
        fornecedores:   'id, nome',
        categorias:     'id, nome',
        obras:          'id, nome',
        preventivas_itens:    'id, periodo_maq_vei, veiculo_id',
        servicos_preventiva:  'id, veiculo_id',

        // ===== Transacionais (CRUD offline + queue) =====
        abastecimentos:       'id, _local_id, veiculo_id, data, _sync_status',
        diario_bordo:         'id, _local_id, veiculo_id, data, _sync_status',
        checklists:           'id, obra_id',
        checklist_itens:      'id, checklist_id',
        checklist_servicos:   'id, _local_id, checklist_id, veiculo_id, data, _sync_status',
        checklist_execucoes:  'id, _local_id, checklist_servico_id, _sync_status',
        locacoes:             'id, veiculo_id, status',

        // ===== Fila de mutações + meta =====
        sync_queue:     '++id, table, op, status, created_at, [status+created_at]',
        meta:           'key',
    });

    // ---------- v2: adiciona ciclo_status em diario_bordo e checklist_servicos ----------
    // Regra do legado: motorista só pode ter 1 diário/checklist ABERTO por vez.
    // ciclo_status: 'ABERTO' | 'FECHADO'
    // Dexie migra automaticamente sem perder dados — apenas adiciona índices.
    db.version(2).stores({
        diario_bordo:       'id, _local_id, veiculo_id, data, _sync_status, ciclo_status, user_id, [ciclo_status+user_id]',
        checklist_servicos: 'id, _local_id, checklist_id, veiculo_id, data, _sync_status, ciclo_status, tipo, user_id, [ciclo_status+user_id]',
    });

    // ---------- v3: checklists agora indexa veiculo_id (não obra_id) ----------
    // Razão: a tabela veiculo_checklist do backend tem id_veiculo (não id_obra).
    // Mantém o índice obra_id por compatibilidade, mas o cliente passa a usar veiculo_id.
    db.version(3).stores({
        checklists:      'id, veiculo_id, obra_id',
        checklist_itens: 'id, checklist_id, veiculo_id',
    });

    // ---------- v4: credenciais do login offline (arquitetura.md §5) ----------
    // Guarda o hash PBKDF2 (+ salt + iterações) do ÚLTIMO usuário que logou
    // online neste device. NUNCA a senha em texto puro. Ver offline/offlineAuth.js.
    db.version(4).stores({
        credenciais: 'id',
    });

    // ---------- v5: indexa local_id na sync_queue ----------
    // syncQueue funde updates/deletes no CREATE pendente via where('local_id') —
    // sem o índice o Dexie lança "KeyPath local_id on object store sync_queue
    // is not indexed" (visto em campo ao fechar o diário de bordo).
    db.version(5).stores({
        sync_queue: '++id, table, op, status, local_id, created_at, [status+created_at]',
    });
    db.version(6).stores({
        romaneios: 'id, romaneio_id, current, status',
        romaneio_recebimentos: 'id, _local_id, client_uuid, version_id, _sync_status, created_at',
        romaneio_acoes: 'id, _local_id, client_uuid, version_id, acao, _sync_status, created_at',
    });
    // ---------- v7: Defeitos 3D ----------
    // modelos_3d: o GLB (ArrayBuffer) e o nome das peças, guardados para marcar
    //             a peça sem rede. Troca quando o hash do servidor muda. Em modelo
    //             protegido o arquivo fica cifrado e `chave` é a CryptoKey que o abre.
    // defeitos_3d: defeitos do veículo (do servidor) + os registrados no aparelho
    //             ainda não enviados (id = client_uuid enquanto pendente).
    db.version(7).stores({
        modelos_3d: 'id',
        defeitos_3d: 'id, _local_id, client_uuid, veiculo_id, _sync_status, registrado_em',
    });
    // ---------- v8: fotos do defeito ----------
    // Uma linha por foto, ligada ao defeito pelo client_uuid dele. Pendente: a imagem (dataUrl);
    // enviada: o endereço no servidor, até a lista do veículo ser lida de novo.
    db.version(8).stores({
        defeitos_3d_fotos: 'id, _local_id, client_uuid, defeito_uuid, _sync_status',
    });
    return db;
}

// A base anterior guarda credencial, sessão e pendências legadas. Sua fila
// não é adotada por outra empresa sem vínculo comprovado.
export const authDb = database('sys_multiempresa_offline');
export let db;
export let activeScope;

export function selectOfflineDatabase(scope) {
    if (!/^[1-9]\d*:[1-9]\d*(?::[1-9]\d*)?$/.test(scope)) throw new Error('Contexto offline inválido.');
    if (activeScope && activeScope !== scope) {
        window.location.reload();
        throw new Error('Atualizando a empresa ativa.');
    }
    if (!db) {
        activeScope = scope;
        db = database('sys_multiempresa_offline_' + scope);
    }
    return db.open();
}

// -----------------------------------------------------------------------------
// API utilitária para gerar IDs locais temporários
// -----------------------------------------------------------------------------
export function newLocalId(prefix = 'local') {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return `${prefix}_${crypto.randomUUID()}`;
    }
    return `${prefix}_${Date.now()}_${Math.random().toString(36).slice(2, 9)}`;
}

// -----------------------------------------------------------------------------
// Helpers de meta (última sincronização por tabela, current user, etc.)
// -----------------------------------------------------------------------------
export async function setMeta(key, value) {
    await db.meta.put({ key, value, updated_at: new Date().toISOString() });
}

export async function getMeta(key, defaultValue = null) {
    const row = await db.meta.get(key);
    return row?.value ?? defaultValue;
}

export async function getLastSync(tableName) {
    return await getMeta(`last_sync:${tableName}`, null);
}

export async function setLastSync(tableName, isoDate = null) {
    await setMeta(`last_sync:${tableName}`, isoDate || new Date().toISOString());
}

// -----------------------------------------------------------------------------
// Limpa todos os dados locais (útil em logout).
// Por padrão PRESERVA 'credenciais' — apagá-la desabilitaria o login offline
// até o próximo acesso online (ver offline/offlineAuth.js). Passe
// { keepCredentials: false } para um wipe completo (ex.: troca de device).
// -----------------------------------------------------------------------------
export async function clearAllLocal({ keepCredentials = true } = {}) {
    const names = db.tables
        .map(t => t.name)
        .filter(name => !(keepCredentials && name === 'credenciais'));
    await db.transaction('rw', names, async () => {
        for (const name of names) {
            await db.table(name).clear();
        }
    });
}

export { db as default };
