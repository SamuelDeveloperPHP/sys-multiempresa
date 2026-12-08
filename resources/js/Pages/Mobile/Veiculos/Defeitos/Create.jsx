// resources/js/Pages/Mobile/Veiculos/Defeitos/Create.jsx
// -----------------------------------------------------------------------------
// Apontar defeito no modelo 3D do veículo (app de campo, offline-first).
//
//   - O modelo 3D e o nome das peças vêm do aparelho (IndexedDB); com rede, a
//     tela confere se o modelo mudou e baixa de novo só nesse caso.
//   - O motorista toca a peça, escolhe o tipo e descreve. O GPS é lido ao abrir
//     a tela (funciona sem internet); sem posição, vai o motivo.
//   - "Salvar" grava no aparelho e põe na fila; o envio é pelo Sincronizar (ou
//     "Enviar agora", com rede). O servidor deduplica pelo client_uuid.
// -----------------------------------------------------------------------------

import { useCallback, useContext, useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import Visualizador3D from '@/Components/Frota/Visualizador3D';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import repo, { TIPOS } from '@/offline/repositories/defeitos3dRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import useSyncStatus from '@/offline/hooks/useSyncStatus';
import { obterPosicao } from '@/offline/geolocalizacao';

const STATUS = {
    aberto: { label: 'Aberto', cls: 'bg-red-100 text-red-700' },
    em_andamento: { label: 'Em andamento', cls: 'bg-amber-100 text-amber-700' },
    resolvido: { label: 'Resolvido', cls: 'bg-green-100 text-green-700' },
    cancelado: { label: 'Cancelado', cls: 'bg-gray-200 text-gray-600' },
};

const dataHora = (iso) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—');
const nomeDaPeca = (pecas, parte) => (parte ? pecas?.[parte]?.rotulo ?? parte.replaceAll('_', ' ') : null);

export default function DefeitoCreate({ veiculoId }) {
    const id = Number(veiculoId || window.location.pathname.split('/').reverse()[1]);
    const grants = useContext(GrantedModules);
    const podeListar = allows(grants, 'frota.defeitos-3d', 'list');
    const { online } = useOnlineStatus();
    const { sync, syncing } = useSyncStatus();

    const [veiculo, setVeiculo] = useState(undefined); // undefined = lendo; null = não está no aparelho
    const [modelo, setModelo] = useState(null);
    const [situacaoModelo, setSituacaoModelo] = useState('lendo'); // lendo | baixando | pronto | sem-modelo | indisponivel
    const [url, setUrl] = useState(null);
    const [selecao, setSelecao] = useState(null); // { parte_nome, ponto_modelo, ponto_local }
    const [emDestaque, setEmDestaque] = useState(null); // defeito mostrado no modelo
    const [tipo, setTipo] = useState('');
    const [descricao, setDescricao] = useState('');
    const [gps, setGps] = useState({ estado: 'buscando' });
    const gpsPromessa = useRef(null);
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState(null);
    const [salvo, setSalvo] = useState(null);

    const defeitos = useLiveQuery(() => repo.listarDoVeiculo(id), [id], []);

    // ---- Veículo (do aparelho; com rede, atualiza) e defeitos do servidor ----
    useEffect(() => {
        let vivo = true;
        (async () => {
            const local = (await veiculosRepo.find(id))?.veiculo ?? null;
            if (!vivo) return;
            setVeiculo(local);
            if (!online) return;
            try {
                const fresco = await veiculosRepo.syncOne(id);
                if (vivo && fresco?.veiculo?.id) setVeiculo(fresco.veiculo);
            } catch { /* segue com o do aparelho */ }
            if (podeListar) repo.syncDoVeiculo(id).catch(() => {});
        })();
        return () => { vivo = false; };
    }, [id]); // eslint-disable-line react-hooks/exhaustive-deps

    // ---- Modelo 3D: o do aparelho na hora; com rede, confere/baixa ----
    const modeloId = veiculo?.modelo_3d_id ? Number(veiculo.modelo_3d_id) : null;
    useEffect(() => {
        if (veiculo === undefined) return undefined;
        if (!modeloId) { setModelo(null); setSituacaoModelo('sem-modelo'); return undefined; }
        let vivo = true;
        (async () => {
            const local = await repo.modeloLocal(modeloId);
            if (!vivo) return;
            if (local) { setModelo(local); setSituacaoModelo('pronto'); }
            if (!online) { if (!local) setSituacaoModelo('indisponivel'); return; }
            if (!local) setSituacaoModelo('baixando');
            try {
                const novo = await repo.baixarModelo(modeloId);
                if (vivo && novo && novo.hash !== local?.hash) { setModelo(novo); setSituacaoModelo('pronto'); }
            } catch {
                if (vivo && !local) setSituacaoModelo('indisponivel');
            }
        })();
        return () => { vivo = false; };
    }, [veiculo === undefined, modeloId]); // eslint-disable-line react-hooks/exhaustive-deps

    // O GLB guardado vira um endereço local (blob:) para o visualizador.
    useEffect(() => {
        if (!modelo?.arquivo) { setUrl(null); return undefined; }
        const u = URL.createObjectURL(new Blob([modelo.arquivo], { type: 'model/gltf-binary' }));
        setUrl(u);
        return () => URL.revokeObjectURL(u);
    }, [modelo?.id, modelo?.hash]); // eslint-disable-line react-hooks/exhaustive-deps

    // ---- GPS (lido ao abrir a tela; funciona sem internet) ----
    const lerGps = useCallback(() => {
        setGps({ estado: 'buscando' });
        const p = obterPosicao().then((r) => {
            setGps(r.erro ? { estado: 'erro', ...r } : { estado: 'ok', ...r });
            return r;
        });
        gpsPromessa.current = p;
        return p;
    }, []);
    useEffect(() => { lerGps(); }, [lerGps]);

    const pecas = modelo?.pecas ?? {};
    const pecaSelecionada = selecao ? nomeDaPeca(pecas, selecao.parte_nome) : null;

    const aoSelecionar = (s) => {
        setEmDestaque(null);
        setSelecao(s);
        setSalvo(null);
    };

    const salvar = async (e) => {
        e.preventDefault();
        setErro(null);
        if (!tipo) { setErro('Escolha o tipo do defeito.'); return; }
        if (!descricao.trim()) { setErro('Descreva o defeito.'); return; }
        setSalvando(true);
        try {
            // Espera o GPS por no máximo 3 s; depois vai sem posição, com o motivo.
            const posicao = await Promise.race([
                gpsPromessa.current ?? Promise.resolve({ erro: 'Localização não lida.' }),
                new Promise((r) => setTimeout(() => r({ erro: 'Localização ainda não obtida na hora do registro.' }), 3000)),
            ]);
            const registro = await repo.registrar({
                veiculo_id: id,
                modelo_3d_id: selecao ? modelo?.id : null,
                tipo,
                descricao: descricao.trim(),
                parte_nome: selecao?.parte_nome ?? null,
                peca: pecaSelecionada,
                componente: selecao ? pecas[selecao.parte_nome]?.componente ?? null : null,
                ponto_modelo: selecao?.ponto_modelo ?? null,
                ponto_local: selecao?.ponto_local ?? null,
                latitude: posicao.latitude ?? null,
                longitude: posicao.longitude ?? null,
                precisao_m: posicao.precisao_m ?? null,
                geo_erro: posicao.erro ?? null,
            });
            setSalvo(registro);
            setSelecao(null);
            setEmDestaque(registro); // o modelo passa a mostrar o defeito salvo
            setTipo('');
            setDescricao('');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            setErro(err?.message || 'Não foi possível salvar o defeito.');
        } finally {
            setSalvando(false);
        }
    };

    if (veiculo === undefined) {
        return (
            <MobileLayout header="Carregando…">
                <div className="text-center py-12 text-gray-400"><i className="fa-solid fa-spinner fa-spin text-2xl" /></div>
            </MobileLayout>
        );
    }

    if (!veiculo) {
        return (
            <MobileLayout header="Veículo não encontrado" backUrl="/mobile/veiculos">
                <div className="p-4 text-center text-gray-500 text-sm">
                    <p>Este veículo não está no aparelho.</p>
                    {!online && <p className="text-xs mt-2 text-red-600">Conecte-se e atualize a lista de veículos.</p>}
                </div>
            </MobileLayout>
        );
    }

    const destaque = emDestaque && emDestaque.modelo_3d_id === modelo?.id ? emDestaque : null;

    return (
        <MobileLayout header={`Defeitos · ${veiculo.prefixo}`} backUrl={`/mobile/veiculos/${id}`}>
            <Head title={`Defeitos ${veiculo.prefixo}`} />

            <div className="p-3 space-y-3">
                {salvo && (
                    <div className="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg p-3 text-sm space-y-2" role="status">
                        <p>
                            <i className="fa-solid fa-circle-check mr-1" />
                            Defeito salvo no celular{salvo.peca ? ` (${salvo.peca})` : ''}.
                            {' '}Ele vai para o painel quando for enviado.
                        </p>
                        {online ? (
                            <button type="button" onClick={() => sync()} disabled={syncing}
                                className="w-full py-2 rounded-lg bg-emerald-600 text-white font-semibold disabled:opacity-60">
                                {syncing ? <><i className="fa-solid fa-spinner fa-spin mr-1" /> Enviando…</> : <><i className="fa-solid fa-cloud-arrow-up mr-1" /> Enviar agora</>}
                            </button>
                        ) : (
                            <p className="text-xs">Sem rede agora: toque em Sincronizar quando voltar a ter sinal.</p>
                        )}
                    </div>
                )}

                {/* Modelo 3D */}
                <section className="bg-white rounded-xl shadow-sm p-2 space-y-2">
                    {situacaoModelo === 'pronto' && url ? (
                        <>
                            <Visualizador3D url={url} selecionavel onSelecionar={aoSelecionar}
                                defeito={destaque} className="h-[52vh] min-h-[300px]" />
                            <p className="text-sm px-1">
                                {selecao ? (
                                    <>
                                        Peça: <strong>{pecaSelecionada}</strong>
                                        {pecas[selecao.parte_nome]?.componente ? ` · ${pecas[selecao.parte_nome].componente}` : ''}
                                        <span className="block text-xs text-gray-500">Tocou na peça errada? Toque na certa.</span>
                                    </>
                                ) : (
                                    <span className="text-gray-500">Toque na peça com defeito. Arraste para girar.</span>
                                )}
                            </p>
                        </>
                    ) : (
                        <div className="rounded-lg border border-dashed p-4 text-center text-sm text-gray-500">
                            {situacaoModelo === 'lendo' && <span><i className="fa-solid fa-spinner fa-spin mr-1" /> Abrindo o modelo 3D…</span>}
                            {situacaoModelo === 'baixando' && <span><i className="fa-solid fa-spinner fa-spin mr-1" /> Baixando o modelo 3D para usar sem rede…</span>}
                            {situacaoModelo === 'sem-modelo' && <span>Este veículo ainda não tem modelo 3D. Registre o defeito só com a descrição.</span>}
                            {situacaoModelo === 'indisponivel' && (
                                <span>
                                    O modelo 3D deste veículo ainda não foi baixado neste celular. Conecte-se e toque em
                                    {' '}Sincronizar para baixar. Enquanto isso, registre o defeito só com a descrição.
                                </span>
                            )}
                        </div>
                    )}
                </section>

                {/* Formulário */}
                <form onSubmit={salvar} className="bg-white rounded-xl shadow-sm p-3 space-y-3">
                    <div>
                        <p className="block text-xs font-medium text-gray-600 mb-1">Tipo do defeito</p>
                        <div className="flex flex-wrap gap-1.5">
                            {TIPOS.map((t) => (
                                <button key={t} type="button" onClick={() => setTipo(t)} aria-pressed={tipo === t}
                                    className={`px-3 py-1.5 rounded-full border text-sm ${tipo === t ? 'bg-[#557bbb] border-[#557bbb] text-white' : 'bg-white border-gray-300 text-gray-700'}`}>
                                    {t}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div>
                        <label htmlFor="descricao-defeito" className="block text-xs font-medium text-gray-600 mb-1">Descrição</label>
                        <textarea id="descricao-defeito" rows={3} maxLength={5000} value={descricao}
                            onChange={(e) => setDescricao(e.target.value)}
                            placeholder="O que você viu, onde, se dá para rodar…"
                            className="w-full px-3 py-2.5 rounded-lg border border-gray-200 text-sm focus:outline-none focus:border-[#557bbb] focus:ring-1 focus:ring-[#557bbb] resize-none" />
                    </div>

                    <div className="flex items-center justify-between gap-2 text-xs text-gray-600 bg-gray-50 rounded-lg px-3 py-2">
                        <span className="min-w-0">
                            <i className="fa-solid fa-location-dot mr-1 text-gray-400" />
                            {gps.estado === 'buscando' && 'Lendo a localização…'}
                            {gps.estado === 'ok' && `Localização registrada (±${Math.round(gps.precisao_m)} m)`}
                            {gps.estado === 'erro' && <span className="text-amber-700">{gps.erro}</span>}
                        </span>
                        {gps.estado === 'erro' && (
                            <button type="button" onClick={lerGps} className="shrink-0 text-[#557bbb] font-medium">Tentar de novo</button>
                        )}
                    </div>

                    {erro && <p className="text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg px-3 py-2">{erro}</p>}

                    <button type="submit" disabled={salvando}
                        className="w-full py-3 bg-emerald-600 text-white rounded-lg font-semibold text-sm disabled:opacity-60">
                        {salvando
                            ? <><i className="fa-solid fa-spinner fa-spin mr-1" /> Salvando…</>
                            : <><i className="fa-solid fa-floppy-disk mr-1" /> Salvar defeito</>}
                    </button>
                    <p className="text-[11px] text-gray-400 text-center">
                        Fica salvo no celular, mesmo sem internet, e é enviado ao sincronizar.
                    </p>
                </form>

                {/* Defeitos do veículo */}
                {(podeListar || defeitos.some((d) => d._sync_status !== 'synced')) && (
                    <section className="bg-white rounded-xl shadow-sm p-3">
                        <h3 className="text-sm font-semibold text-[#557bbb] mb-2">
                            <i className="fa-solid fa-list mr-1.5" /> Defeitos deste veículo
                        </h3>
                        {defeitos.length === 0 ? (
                            <p className="text-center text-xs text-gray-400 py-3">Nenhum defeito registrado.</p>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {defeitos.map((d) => {
                                    const noModelo = d.parte_nome && d.modelo_3d_id === modelo?.id && url;
                                    return (
                                        <li key={d.id} className="py-2">
                                            <button type="button" disabled={!noModelo}
                                                onClick={() => { setSelecao(null); setEmDestaque(d); window.scrollTo({ top: 0, behavior: 'smooth' }); }}
                                                className="w-full text-left">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-sm text-gray-800 truncate">
                                                        <strong>{d.tipo}</strong>{(d.peca || d.parte_nome) ? ` · ${d.peca || nomeDaPeca(pecas, d.parte_nome)}` : ''}
                                                    </span>
                                                    <Situacao d={d} />
                                                </div>
                                                <p className="text-xs text-gray-500 line-clamp-2">{d.descricao}</p>
                                                <p className="text-[11px] text-gray-400 mt-0.5">
                                                    {dataHora(d.registrado_em)}{d.meu ? ' · por você' : ''}
                                                    {d.tem_manutencao ? ' · OS aberta' : ''}
                                                    {noModelo ? ' · toque para ver no modelo' : ''}
                                                </p>
                                                {d._sync_status === 'rejected' && d._sync_error && (
                                                    <p className="text-[11px] text-red-700 mt-0.5">{d._sync_error}</p>
                                                )}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>
                )}
            </div>
        </MobileLayout>
    );
}

function Situacao({ d }) {
    if (d._sync_status === 'pending_create') {
        return <span className="shrink-0 px-2 py-0.5 rounded text-[11px] bg-amber-100 text-amber-800">Pendente de envio</span>;
    }
    if (d._sync_status === 'rejected') {
        return <span className="shrink-0 px-2 py-0.5 rounded text-[11px] bg-red-100 text-red-700">Recusado</span>;
    }
    const s = STATUS[d.status];
    return <span className={`shrink-0 px-2 py-0.5 rounded text-[11px] ${s?.cls ?? 'bg-gray-100'}`}>{s?.label ?? d.status}</span>;
}
