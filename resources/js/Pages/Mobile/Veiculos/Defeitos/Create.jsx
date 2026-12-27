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
import repo, { MAX_FOTOS, TIPOS } from '@/offline/repositories/defeitos3dRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import useSyncStatus from '@/offline/hooks/useSyncStatus';
import { obterPosicao } from '@/offline/geolocalizacao';
import CameraCapture from '@/Components/Mobile/CameraCapture';
import { GRAVIDADES, STATUS as SITUACOES, abertoNaPeca } from '@/utils/defeitos3d';
import { Aviso, Campo, FaixaVeiculo, Opcoes, SeloEnvio, botao, patio } from '@/Components/Mobile/Patio';

const STATUS = {
    aberto: { label: 'Aberto', cls: 'bg-red-700 text-white' },
    em_andamento: { label: 'Em andamento', cls: 'bg-patio-amarelo text-patio-ink' },
    resolvido: { label: 'Resolvido', cls: 'bg-patio-ink text-white' },
    cancelado: { label: 'Cancelado', cls: 'bg-patio-painel text-[#45453F]' },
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
    const [gravidade, setGravidade] = useState('');
    const [fotos, setFotos] = useState([]);
    const [camera, setCamera] = useState(false);
    const [gps, setGps] = useState({ estado: 'buscando' });
    const gpsPromessa = useRef(null);
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState(null);
    const [tentou, setTentou] = useState(false); // depois do 1º toque em Salvar, marca o que falta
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

    // O arquivo guardado vira um endereço local (blob:) para o visualizador (cifrado, se o modelo é protegido).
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
    const repetido = abertoNaPeca(defeitos, selecao?.parte_nome);

    const aoSelecionar = (s) => {
        setEmDestaque(null);
        setSelecao(s);
        setSalvo(null);
    };

    const salvar = async (e) => {
        e.preventDefault();
        setErro(null);
        setTentou(true);
        if (!tipo || !gravidade || !descricao.trim()) { setErro('Falta preencher o que está marcado em vermelho.'); return; }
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
                gravidade,
                fotos,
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
            setGravidade('');
            setFotos([]);
            setTentou(false);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (err) {
            setErro(err?.message || 'Não foi possível salvar o defeito.');
        } finally {
            setSalvando(false);
        }
    };

    if (veiculo === undefined) {
        return (
            <MobileLayout header="Registrar defeito">
                <div className="text-center py-12 text-patio-cinza"><i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" /></div>
            </MobileLayout>
        );
    }

    if (!veiculo) {
        return (
            <MobileLayout header="Registrar defeito" backUrl="/mobile/veiculos">
                <div className="p-4">
                    <Aviso tipo="atencao">
                        Este veículo não está no aparelho.{!online && ' Conecte-se e atualize a lista de veículos.'}
                    </Aviso>
                </div>
            </MobileLayout>
        );
    }

    const destaque = emDestaque && emDestaque.modelo_3d_id === modelo?.id ? emDestaque : null;
    const faltaTipo = tentou && !tipo;
    const faltaDescricao = tentou && !descricao.trim();

    return (
        <MobileLayout header="Registrar defeito" backUrl={`/mobile/veiculos/${id}`}>
            <Head title={`Defeitos ${veiculo.prefixo}`} />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">Toque na peça com defeito, escolha o tipo e descreva.</p>
            </FaixaVeiculo>

            <div className="p-4 space-y-3">
                {salvo && (
                    <div className="space-y-2" role="status">
                        <Aviso tipo="ok">
                            Defeito salvo no celular{salvo.peca ? ` (${salvo.peca})` : ''}. Ele vai para o painel quando for enviado.
                        </Aviso>
                        {online ? (
                            <button type="button" onClick={() => sync()} disabled={syncing} className={`${botao('principal', 'compacto')} w-full`}>
                                {syncing
                                    ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Enviando…</>
                                    : <><i className="fa-solid fa-cloud-arrow-up" aria-hidden="true" /> Enviar agora</>}
                            </button>
                        ) : (
                            <Aviso tipo="pendente">Sem rede agora: toque em Sincronizar quando voltar a ter sinal.</Aviso>
                        )}
                    </div>
                )}

                {/* Modelo 3D */}
                <section className={`${patio.cartao} overflow-hidden`} aria-label="Modelo 3D do veículo">
                    {situacaoModelo === 'pronto' && url ? (
                        <>
                            <Visualizador3D url={url} chave={modelo.chave} selecionavel onSelecionar={aoSelecionar}
                                defeito={destaque} className="h-[52vh] min-h-[300px]" />
                            <div className="border-t-2 border-patio-ink px-4 py-3" aria-live="polite">
                                {selecao ? (
                                    <>
                                        <p className={patio.rotulo}>Peça escolhida</p>
                                        <p className="font-patio-cond text-[24px] font-bold leading-tight">
                                            {pecaSelecionada}
                                            {pecas[selecao.parte_nome]?.componente && (
                                                <span className="text-[16px] font-semibold text-[#45453F]"> · {pecas[selecao.parte_nome].componente}</span>
                                            )}
                                        </p>
                                        <p className="text-[13px] text-patio-cinza mt-0.5">Tocou na peça errada? Toque na certa.</p>
                                        {repetido && (
                                            <div className="mt-2">
                                                <Aviso tipo="atencao">
                                                    Esta peça já tem um defeito {SITUACOES[repetido.status].label.toLowerCase()}: {repetido.tipo}, de {dataHora(repetido.registrado_em)}.
                                                    Registre outro só se for um problema diferente.
                                                </Aviso>
                                            </div>
                                        )}
                                    </>
                                ) : (
                                    <p className="text-[16px] font-semibold">
                                        <i className="fa-solid fa-hand-pointer mr-2" aria-hidden="true" />
                                        Toque na peça com defeito. Arraste para girar.
                                    </p>
                                )}
                            </div>
                        </>
                    ) : (
                        <div className="p-4">
                            {situacaoModelo === 'lendo' && <Aviso tipo="info"><i className="fa-solid fa-spinner fa-spin mr-1" aria-hidden="true" /> Abrindo o modelo 3D…</Aviso>}
                            {situacaoModelo === 'baixando' && <Aviso tipo="info"><i className="fa-solid fa-spinner fa-spin mr-1" aria-hidden="true" /> Baixando o modelo 3D para usar sem rede…</Aviso>}
                            {situacaoModelo === 'sem-modelo' && <Aviso tipo="info">Este veículo ainda não tem modelo 3D. Registre o defeito só com a descrição.</Aviso>}
                            {situacaoModelo === 'indisponivel' && (
                                <Aviso tipo="atencao">
                                    O modelo 3D deste veículo ainda não foi baixado neste celular. Conecte-se e toque em
                                    Sincronizar para baixar. Enquanto isso, registre o defeito só com a descrição.
                                </Aviso>
                            )}
                        </div>
                    )}
                </section>

                {/* Formulário */}
                <form onSubmit={salvar} noValidate className={`${patio.cartao} p-4 space-y-4`}>
                    <div>
                        <Opcoes rotulo="Tipo do defeito" obrigatorio opcoes={TIPOS} valor={tipo} onChange={setTipo} colunas={3} />
                        {faltaTipo && <p className={patio.erroDoCampo}>Escolha o tipo do defeito.</p>}
                    </div>

                    <fieldset>
                        <legend className={patio.rotulo}>Dá para rodar?<span className="text-red-700 ml-0.5" aria-hidden="true">*</span></legend>
                        <div className="grid grid-cols-1 gap-2" role="radiogroup" aria-label="Dá para rodar?">
                            {Object.entries(GRAVIDADES).map(([k, g]) => (
                                <button key={k} type="button" role="radio" aria-checked={gravidade === k} onClick={() => setGravidade(k)}
                                    className={`min-h-12 px-3 py-2 rounded-md border-2 border-patio-ink text-left text-[15px] font-bold leading-tight ${
                                        gravidade === k ? 'bg-patio-ink text-patio-amarelo' : 'bg-white text-patio-ink active:bg-patio-painel'}`}>
                                    {g.ajuda}
                                </button>
                            ))}
                        </div>
                        {tentou && !gravidade && <p className={patio.erroDoCampo}>Diga se dá para rodar.</p>}
                    </fieldset>

                    <Campo rotulo="O que aconteceu" htmlFor="descricao-defeito" obrigatorio erro={faltaDescricao ? 'Descreva o defeito.' : null}>
                        <textarea id="descricao-defeito" rows={4} maxLength={5000} value={descricao}
                            onChange={(e) => setDescricao(e.target.value)}
                            placeholder="O que você viu e onde"
                            aria-invalid={faltaDescricao ? 'true' : undefined}
                            className={faltaDescricao ? patio.textoLongoComErro : patio.textoLongo} />
                    </Campo>

                    <div>
                        <p className={patio.rotulo}>Fotos (até {MAX_FOTOS})</p>
                        <div className="grid grid-cols-3 gap-2">
                            {fotos.map((f, i) => (
                                <div key={f.slice(-40)} className="relative aspect-square overflow-hidden rounded-md border-2 border-patio-ink">
                                    <img src={f} alt={`Foto ${i + 1} do defeito`} className="h-full w-full object-cover" />
                                    <button type="button" aria-label={`Tirar a foto ${i + 1}`} onClick={() => setFotos(fotos.filter((x) => x !== f))}
                                        className="absolute right-0 top-0 h-11 w-11 bg-patio-ink text-white"><i className="fa-solid fa-xmark" aria-hidden="true" /></button>
                                </div>
                            ))}
                            {fotos.length < MAX_FOTOS && (
                                <button type="button" onClick={() => setCamera(true)} className="flex aspect-square flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-patio-ink text-[14px] font-bold active:bg-patio-painel">
                                    <i className="fa-solid fa-camera text-[22px]" aria-hidden="true" /> Tirar foto
                                </button>
                            )}
                        </div>
                    </div>

                    <div className="flex items-center gap-3 border-2 border-patio-painel rounded-md px-3 py-2.5">
                        <i className={`fa-solid fa-location-dot text-[20px] ${gps.estado === 'ok' ? 'text-patio-ink' : 'text-patio-cinza'}`} aria-hidden="true" />
                        <p className="flex-1 min-w-0 text-[14px] font-semibold" aria-live="polite">
                            {gps.estado === 'buscando' && 'Lendo a localização…'}
                            {gps.estado === 'ok' && `Localização registrada (±${Math.round(gps.precisao_m)} m)`}
                            {gps.estado === 'erro' && <span className="text-red-700">{gps.erro}</span>}
                        </p>
                        {gps.estado === 'erro' && (
                            <button type="button" onClick={lerGps} className={botao('secundario', 'compacto')}>De novo</button>
                        )}
                    </div>

                    {erro && <Aviso tipo="erro">{erro}</Aviso>}

                    <button type="submit" disabled={salvando} className={`${patio.botaoPrincipal} w-full`}>
                        {salvando
                            ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Salvando…</>
                            : <><i className="fa-solid fa-floppy-disk" aria-hidden="true" /> Salvar defeito</>}
                    </button>
                    <p className="text-[13px] text-patio-cinza text-center">
                        Fica salvo no celular, mesmo sem internet, e é enviado ao sincronizar.
                    </p>
                </form>

                {/* Defeitos do veículo */}
                {(podeListar || defeitos.some((d) => d._sync_status !== 'synced')) && (
                    <section className={patio.cartao} aria-label="Defeitos deste veículo">
                        <h2 className={`${patio.titulo} px-4 pt-4 pb-2`}>Defeitos deste veículo</h2>
                        {defeitos.length === 0 ? (
                            <p className="text-center text-[15px] text-patio-cinza px-4 pb-4">Nenhum defeito registrado.</p>
                        ) : (
                            <ul className="divide-y-2 divide-patio-painel">
                                {defeitos.map((d) => {
                                    const noModelo = d.parte_nome && d.modelo_3d_id === modelo?.id && url;
                                    return (
                                        <li key={d.id}>
                                            <button type="button" disabled={!noModelo}
                                                onClick={() => { setSelecao(null); setEmDestaque(d); window.scrollTo({ top: 0, behavior: 'smooth' }); }}
                                                className="w-full text-left px-4 py-3 enabled:active:bg-patio-painel">
                                                <div className="flex items-start justify-between gap-2">
                                                    <p className="text-[16px] font-bold leading-snug min-w-0">
                                                        {d.tipo}
                                                        {(d.peca || d.parte_nome) && <span className="font-semibold text-[#45453F]"> · {d.peca || nomeDaPeca(pecas, d.parte_nome)}</span>}
                                                    </p>
                                                    <Situacao d={d} />
                                                </div>
                                                <p className="text-[14px] text-[#45453F] line-clamp-2 mt-0.5">{d.descricao}</p>
                                                {d.solucao && <p className="mt-1 text-[14px] font-semibold">{d.status === 'resolvido' ? 'Feito: ' : 'Motivo: '}{d.solucao}</p>}
                                                <p className="text-[13px] text-patio-cinza mt-1">
                                                    {GRAVIDADES[d.gravidade] ? `${GRAVIDADES[d.gravidade].ajuda} · ` : ''}
                                                    {dataHora(d.registrado_em)}{d.meu ? ' · por você' : ''}
                                                    {d.tem_manutencao ? ' · OS aberta' : ''}
                                                </p>
                                                {noModelo && (
                                                    <p className="text-[13px] font-bold mt-1">
                                                        <i className="fa-solid fa-cube mr-1" aria-hidden="true" /> Toque para ver no modelo
                                                    </p>
                                                )}
                                                {d._sync_status === 'rejected' && d._sync_error && (
                                                    <p className={patio.erroDoCampo}>{d._sync_error}</p>
                                                )}
                                            </button>
                                            <FotosDoDefeito fotos={d.fotos} online={online} />
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>
                )}
            </div>
            <CameraCapture isOpen={camera} onClose={() => setCamera(false)} title="Foto do defeito" maxDimension={1280}
                onCapture={(r) => { setFotos((atual) => [...atual, r.dataUrl].slice(0, MAX_FOTOS)); setCamera(false); }} />
        </MobileLayout>
    );
}

/** As fotos só são baixadas quando o motorista pede: a lista abre rápido e gasta pouca internet. */
function FotosDoDefeito({ fotos = [], online }) {
    const [aberto, setAberto] = useState(false);
    if (!fotos.length) return null;
    const pendentes = fotos.filter((f) => f.pendente).length;
    const erro = fotos.find((f) => f.erro)?.erro;
    return (
        <div className="px-4 pb-3">
            <button type="button" aria-expanded={aberto} onClick={() => setAberto(!aberto)} className="min-h-11 text-[14px] font-bold underline underline-offset-2">
                {aberto ? 'Esconder fotos' : `Ver ${fotos.length === 1 ? 'a foto' : `as ${fotos.length} fotos`}`}{pendentes ? ` · ${pendentes} por enviar` : ''}
            </button>
            {erro && <p className={patio.erroDoCampo}>{erro}</p>}
            {aberto && (
                <div className="space-y-2">
                    {fotos.map((f) => (!f.pendente && !online
                        ? <p key={f.id} className="text-[14px] text-patio-cinza">Conecte-se para ver esta foto.</p>
                        : <img key={f.id} src={f.src} alt={f.momento === 'conserto' ? 'Foto do conserto' : 'Foto do defeito'} className="w-full rounded-md border-2 border-patio-ink" />))}
                </div>
            )}
        </div>
    );
}

function Situacao({ d }) {
    if (d._sync_status === 'pending_create' || d._sync_status === 'rejected') {
        return <span className="shrink-0"><SeloEnvio status={d._sync_status} /></span>;
    }
    const s = STATUS[d.status];
    return (
        <span className={`shrink-0 inline-block px-2 py-0.5 rounded text-[12px] font-bold uppercase tracking-wide ${s?.cls ?? 'bg-patio-painel'}`}>
            {s?.label ?? d.status}
        </span>
    );
}
