// resources/js/Pages/Mobile/Romaneios/Index.jsx
// -----------------------------------------------------------------------------
// Romaneios do motorista, no visual "Pátio".
//
// Lista: primeiro os que esperam o aceite dele, depois os em andamento e os
// anteriores. Detalhe: o romaneio inteiro para conferir (trajeto, pessoas,
// itens e totais) e, no fim, o aceite: ele marca que conferiu e toca em
// "Aceitar romaneio". Depois do aceite vêm iniciar, registrar a conferência
// na entrega e concluir.
//
// Tudo é lido do aparelho e as ações entram na fila de envio, como antes; o
// estado só muda de verdade quando o servidor confirma. A lista se atualiza
// sozinha com a internet ligada (useRomaneiosProntos). "?versao=ID" abre um
// romaneio direto (faixa "Romaneio pronto" e notificação do celular).
// -----------------------------------------------------------------------------
import { useContext, useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { getMeta } from '@/offline/db';
import { downloadRomaneios, queueRomaneioAction } from '@/offline/repositories/romaneiosRepo';
import { confirmedReceipt, effectivePhase } from '@/offline/romaneioState';
import { estadoParaMotorista, lugarCurto, numeroBr } from '@/offline/romaneiosProntos';
import useRomaneiosProntos from '@/offline/hooks/useRomaneiosProntos';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import useSyncStatus from '@/offline/hooks/useSyncStatus';
import { permissaoDeAviso, pedirPermissaoDeAviso } from '@/offline/avisoNoCelular';
import { patio, botao, Aviso, Campo, Destaque, FaixaVeiculo } from '@/Components/Mobile/Patio';
import CargaDoRomaneio from '@/Components/Mobile/CargaDoRomaneio';

const SLUG = 'frota.romaneios-recebimentos';
const ACOES = { iniciar: 'Iniciar execução', conferir: 'Registrar conferência', concluir: 'Concluir execução' };
const PENDENTE = ['pending_create', 'pending_update'];

const TONS = {
    aceite: 'bg-patio-amarelo text-patio-ink',
    ativo: 'bg-patio-ink text-patio-amarelo border border-patio-amarelo',
    fim: 'bg-patio-painel text-patio-ink',
    cancelado: 'bg-red-700 text-white',
    antigo: 'bg-patio-painel text-patio-cinza',
};

function Selo({ estado }) {
    return (
        <span className={`inline-block px-2 py-0.5 rounded text-[12px] font-bold uppercase tracking-wide whitespace-nowrap ${TONS[estado.tom] || TONS.antigo}`}>
            {estado.texto}
        </span>
    );
}

const horaCurta = (iso) => {
    const d = iso ? new Date(iso) : null;
    return d && !Number.isNaN(d.getTime()) ? d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : null;
};

/** Cartão da lista. Os que esperam aceite ganham a faixa amarela "Conferir e aceitar". */
function LinhaRomaneio({ record, estado, esperando, onAbrir }) {
    const s = record.snapshot || {};
    const itens = s.itens || [];
    return (
        <button
            type="button"
            onClick={onAbrir}
            className={`w-full text-left bg-white border-2 border-patio-ink rounded-lg overflow-hidden ${esperando ? 'active:bg-patio-amarelo' : 'active:bg-patio-painel'}`}
        >
            <div className="flex items-center gap-3 px-3.5 py-3">
                <div className="flex-1 min-w-0 space-y-1">
                    <div className="flex items-center gap-2 flex-wrap">
                        <span className="font-patio-cond text-[22px] font-bold leading-none">{record.numero}</span>
                        <span className="text-[13px] font-semibold text-patio-cinza">versão {record.version}</span>
                    </div>
                    <p className="text-[15px] font-semibold leading-snug">
                        {lugarCurto(s.origem_endereco)} <i className="fa-solid fa-arrow-right text-[12px] mx-1" aria-hidden="true" /><span className="sr-only">até</span> {lugarCurto(s.destino_endereco)}
                    </p>
                    <p className="text-[13px] text-[#45453F] truncate">
                        {[s.veiculo?.prefixo, `${itens.length} ${itens.length === 1 ? 'item' : 'itens'}`, `${numeroBr(s.peso_total_kg)} kg`].filter(Boolean).join(' · ')}
                    </p>
                    {!esperando && <Selo estado={estado} />}
                </div>
                <i className="fa-solid fa-chevron-right text-patio-cinza flex-shrink-0" aria-hidden="true" />
            </div>
            {esperando && (
                <span className="flex items-center justify-between bg-patio-amarelo border-t-2 border-patio-ink px-3.5 py-2 font-patio-cond text-[18px] font-bold uppercase">
                    Conferir e aceitar
                    <i className="fa-solid fa-arrow-right" aria-hidden="true" />
                </span>
            )}
        </button>
    );
}

export default function Index() {
    const versaoInicial = Number(new URLSearchParams(window.location.search).get('versao')) || null;
    const grants = useContext(GrantedModules);
    const podeAceitar = allows(grants, SLUG, 'create');
    const podeExecutar = allows(grants, SLUG, 'edit');
    const { online } = useOnlineStatus();
    const { sync, syncing } = useSyncStatus();
    const { carregado, records, receipts, actions, pendentes, emAndamento } = useRomaneiosProntos();
    const atualizadoEm = useLiveQuery(() => getMeta('romaneios_updated_at'), []);

    const [selected, setSelected] = useState(null);
    const [mensagem, setMensagem] = useState(null);
    const [note, setNote] = useState('');
    const [erroNota, setErroNota] = useState(false);
    const [conferi, setConferi] = useState(false);
    const [buscando, setBuscando] = useState(false);
    const [permissao, setPermissao] = useState(permissaoDeAviso());
    const abriuInicial = useRef(false);

    const ordenados = [...records].sort((a, b) => b.id - a.id);
    const record = ordenados.find((r) => r.id === selected);
    const reciboDe = (r) => receipts.find((x) => x.version_id === r?.id);
    const local = reciboDe(record);
    const confirmed = confirmedReceipt(record, local);
    const phase = effectivePhase(record, local, actions);
    const idsPendentes = new Set(pendentes.map((r) => r.id));

    const open = async (item) => {
        setSelected(item.id); setMensagem(null); setNote(''); setErroNota(false); setConferi(false);
        window.scrollTo(0, 0);
        // Registra que o motorista abriu o romaneio (não é aceite).
        if (!actions.some((a) => a.version_id === item.id && a.acao === 'visualizar' && a._sync_status !== 'rejected')) {
            try { await queueRomaneioAction(item, 'visualizar'); } catch { /* já pendente: não atrapalha a leitura */ }
        }
    };

    // Veio da faixa ou da notificação: abre o romaneio assim que ele estiver no aparelho.
    useEffect(() => {
        if (abriuInicial.current || !carregado || !versaoInicial) return;
        const item = records.find((r) => r.id === versaoInicial);
        if (item) { abriuInicial.current = true; open(item); }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [carregado, records]);

    const fechar = () => { setSelected(null); setMensagem(null); window.scrollTo(0, 0); };

    const atualizar = async () => {
        setBuscando(true); setMensagem(null);
        try { await downloadRomaneios(); setMensagem({ tipo: 'ok', texto: 'Romaneios atualizados.' }); }
        catch (e) { setMensagem({ tipo: 'erro', texto: e.message }); }
        finally { setBuscando(false); }
    };

    const act = async (action) => {
        if (!record) return;
        if (action === 'receber' && !conferi) return;
        if (action === 'conferir' && !note.trim()) { setErroNota(true); return; }
        try {
            await queueRomaneioAction(record, action, note);
            // O aviso de "falta enviar" vem da fila (abaixo), não de mensagem.
            setNote(''); setErroNota(false); setMensagem(null);
        } catch (e) {
            setMensagem({ tipo: 'erro', texto: e.message });
        }
    };

    const ativarAvisos = async () => setPermissao(await pedirPermissaoDeAviso());

    // ---------------------------------------------------------------- detalhe
    if (record) {
        const s = record.snapshot || {};
        const estado = estadoParaMotorista(record, phase, local);
        const esperaAceite = idsPendentes.has(record.id);
        const daVersao = actions.filter((a) => a.version_id === record.id && ACOES[a.acao]);
        const acoesAEnviar = daVersao.filter((a) => PENDENTE.includes(a._sync_status));
        const acoesRecusadas = daVersao.filter((a) => a._sync_status === 'rejected');
        const aEnviar = (acao) => acoesAEnviar.some((a) => a.acao === acao);
        const enviarAgora = online && (
            <button type="button" onClick={() => sync()} disabled={syncing} className={`${botao('secundario', 'compacto')} w-full mt-2`}>
                <i className={`fa-solid ${syncing ? 'fa-spinner fa-spin' : 'fa-cloud-arrow-up'}`} aria-hidden="true" />
                {syncing ? 'Enviando…' : 'Enviar agora'}
            </button>
        );

        return (
            <MobileLayout header="Romaneio" backUrl="/mobile/romaneios" hideRomaneioAviso>
                <Head title={`Romaneio ${record.numero}`} />

                <FaixaVeiculo>
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="font-patio-cond text-[30px] font-bold leading-none">{record.numero}</p>
                            <p className="text-[14px] text-patio-claro mt-1.5">
                                Versão {record.version}{s.veiculo?.prefixo ? ` · ${s.veiculo.prefixo}` : ''}
                            </p>
                        </div>
                        <Selo estado={estado} />
                    </div>
                    <div className="grid grid-cols-2 gap-2.5">
                        <Destaque rotulo="Itens" valor={(s.itens || []).length} />
                        <Destaque rotulo="Peso total" valor={`${numeroBr(s.peso_total_kg)} kg`} />
                    </div>
                </FaixaVeiculo>

                <div className="p-4 space-y-4">
                    <button type="button" onClick={fechar} className={`${botao('secundario', 'compacto')} w-full`}>
                        <i className="fa-solid fa-list" aria-hidden="true" /> Voltar à lista
                    </button>

                    {mensagem && <Aviso tipo={mensagem.tipo}>{mensagem.texto}</Aviso>}

                    {!record.current && (
                        <Aviso tipo="atencao">
                            {estado.tom === 'cancelado'
                                ? 'Romaneio cancelado pela gestão.'
                                : estado.texto === 'Em revisão'
                                    ? 'A gestão está revisando este romaneio. Aguarde a nova versão.'
                                    : 'Esta versão foi substituída por uma mais nova. Atualize os romaneios.'}
                        </Aviso>
                    )}
                    {esperaAceite && podeAceitar && <Aviso tipo="atencao">Confira tudo abaixo e aceite no fim da página.</Aviso>}
                    {confirmed && (
                        <Aviso tipo="ok">Aceito em {new Date(confirmed.recebido_em).toLocaleString('pt-BR')}, confirmado pelo servidor.</Aviso>
                    )}
                    {!confirmed && local && (local._sync_status === 'rejected'
                        ? <Aviso tipo="erro">O servidor recusou o aceite. Atualize os romaneios e veja a triagem de sincronização.</Aviso>
                        : <Aviso tipo="pendente">Aceite salvo no aparelho. Falta enviar ao servidor.{enviarAgora}</Aviso>)}
                    {acoesAEnviar.length > 0 && (
                        <Aviso tipo="pendente">
                            {acoesAEnviar.map((a) => ACOES[a.acao]).join(', ')}: salvo no aparelho, falta enviar ao servidor.{enviarAgora}
                        </Aviso>
                    )}
                    {acoesRecusadas.length > 0 && (
                        <Aviso tipo="erro">
                            O servidor recusou: {acoesRecusadas.map((a) => ACOES[a.acao]).join(', ')}. Atualize os romaneios e veja a triagem de sincronização.
                        </Aviso>
                    )}

                    <CargaDoRomaneio snapshot={s} />

                    <section className={`${patio.cartao} px-4 py-3 space-y-2`}>
                        <a
                            href={`/mobile/romaneios/${record.id}/pdf`}
                            target="_blank"
                            rel="noreferrer"
                            className={`${botao('secundario', 'compacto')} w-full`}
                        >
                            <i className="fa-solid fa-file-pdf" aria-hidden="true" /> Abrir PDF{online ? '' : ' (precisa de internet)'}
                        </a>
                        <p className="text-[12px] text-patio-cinza break-all">Código do documento (SHA-256): {record.hash}</p>
                    </section>

                    {/* ------------------------------------------- conferir e aceitar */}
                    {esperaAceite && podeAceitar && (
                        <section className="bg-white border-2 border-patio-ink rounded-lg overflow-hidden">
                            <h2 className="bg-patio-ink text-white px-4 py-2.5 font-patio-cond text-[20px] font-bold uppercase">Conferir e aceitar</h2>
                            <div className="p-4 space-y-3">
                                <label className={`flex items-start gap-3 rounded-md border-2 px-3 py-3 cursor-pointer ${conferi ? 'border-patio-ink bg-[#FFF4CC]' : 'border-patio-ink bg-white'}`}>
                                    <input
                                        type="checkbox"
                                        checked={conferi}
                                        onChange={(e) => setConferi(e.target.checked)}
                                        className="mt-0.5 w-7 h-7 flex-shrink-0 rounded border-2 border-patio-ink text-patio-ink focus:ring-4 focus:ring-patio-amarelo"
                                    />
                                    <span className="text-[16px] font-semibold leading-snug">
                                        Conferi origem, destino e itens e aceito este romaneio.
                                    </span>
                                </label>
                                <p className="text-[13px] text-[#45453F]">
                                    O aceite confirma que você recebeu e leu esta versão. A conferência física da carga é registrada depois, na execução.
                                </p>
                                <button type="button" onClick={() => act('receber')} disabled={!conferi} className={`${patio.botaoPrincipal} w-full`}>
                                    <i className="fa-solid fa-file-signature" aria-hidden="true" /> Aceitar romaneio
                                </button>
                            </div>
                        </section>
                    )}
                    {esperaAceite && !podeAceitar && (
                        <Aviso tipo="info">Seu perfil não pode aceitar romaneios. Fale com a gestão.</Aviso>
                    )}

                    {/* ------------------------------------------- execução */}
                    {record.current && confirmed && podeExecutar && phase === 'recebido' && !aEnviar('iniciar') && (
                        <button type="button" onClick={() => act('iniciar')} className={`${patio.botaoPrincipal} w-full`}>
                            <i className="fa-solid fa-play" aria-hidden="true" /> Iniciar execução
                        </button>
                    )}
                    {record.current && confirmed && podeExecutar && phase === 'em_execucao' && !aEnviar('concluir') && (
                        <section className={`${patio.cartao} p-4 space-y-3`}>
                            <Campo
                                rotulo="Conferência na entrega"
                                htmlFor="romaneio-conferencia"
                                erro={erroNota ? 'Escreva o resultado da conferência e as ressalvas.' : null}
                            >
                                <textarea
                                    id="romaneio-conferencia"
                                    rows={3}
                                    maxLength={2000}
                                    value={note}
                                    onChange={(e) => { setNote(e.target.value); if (e.target.value.trim()) setErroNota(false); }}
                                    placeholder="Resultado da conferência e ressalvas"
                                    className={erroNota ? patio.textoLongoComErro : patio.textoLongo}
                                />
                            </Campo>
                            <div className="flex flex-wrap gap-2">
                                {!aEnviar('conferir') && (
                                    <button type="button" onClick={() => act('conferir')} className={`${patio.botaoSecundario} flex-1`}>
                                        Registrar conferência
                                    </button>
                                )}
                                <button type="button" onClick={() => act('concluir')} className={`${patio.botaoPrincipal} w-full`}>
                                    <i className="fa-solid fa-flag-checkered" aria-hidden="true" /> Concluir execução
                                </button>
                            </div>
                        </section>
                    )}
                    {record.current && confirmed && podeExecutar && ['recebido', 'em_execucao'].includes(phase) && (
                        <p className="text-[13px] text-[#45453F]">O estado só muda depois que o servidor confirmar a ação.</p>
                    )}

                    <p className="text-[13px] text-patio-cinza">
                        Abrir esta tela ou o PDF não confirma o aceite, a conferência física nem a entrega ao destinatário.
                    </p>
                </div>
            </MobileLayout>
        );
    }

    // ---------------------------------------------------------------- lista
    // Em andamento primeiro (é com eles que o motorista ainda tem o que fazer), depois os demais.
    const idsEmAndamento = new Set(emAndamento.map((r) => r.id));
    const outros = ordenados
        .filter((r) => !idsPendentes.has(r.id))
        .sort((a, b) => Number(idsEmAndamento.has(b.id)) - Number(idsEmAndamento.has(a.id)) || b.id - a.id);
    const quando = horaCurta(atualizadoEm);

    return (
        <MobileLayout header="Romaneios" backUrl="/mobile/veiculos" hideRomaneioAviso>
            <Head title="Meus romaneios" />

            <FaixaVeiculo>
                <div className="grid grid-cols-2 gap-2.5">
                    <Destaque rotulo="Para aceitar" valor={carregado ? pendentes.length : '…'} amarelo={pendentes.length > 0} />
                    <Destaque rotulo="No aparelho" valor={carregado ? records.length : '…'} />
                </div>
                <p className="text-[14px] text-patio-claro">
                    {quando ? `Atualizado em ${quando}` : 'Ainda não atualizado neste aparelho'}
                    {online ? ' · atualiza sozinho com internet' : ' · sem internet agora'}
                    {buscando && <i className="fa-solid fa-rotate fa-spin ml-2 text-xs" aria-label="Atualizando" />}
                </p>
            </FaixaVeiculo>

            <div className="p-4 space-y-5">
                {permissao === 'default' && (
                    <section className={`${patio.cartao} p-4 space-y-3`}>
                        <div className="flex items-start gap-3">
                            <i className="fa-solid fa-bell text-[22px] mt-0.5" aria-hidden="true" />
                            <p className="text-[15px] font-semibold leading-snug">
                                Receba um aviso no celular quando chegar romaneio novo, mesmo com o app em segundo plano.
                            </p>
                        </div>
                        <button type="button" onClick={ativarAvisos} className={`${botao('secundario', 'compacto')} w-full`}>
                            Ativar avisos
                        </button>
                    </section>
                )}
                {permissao === 'denied' && (
                    <Aviso tipo="info">Os avisos do celular estão bloqueados para este app. Libere nas configurações do navegador para ser avisado de romaneio novo.</Aviso>
                )}

                {mensagem && <Aviso tipo={mensagem.tipo}>{mensagem.texto}</Aviso>}

                {pendentes.length > 0 && (
                    <section className="space-y-2.5">
                        <h2 className={patio.rotulo}>Para conferir e aceitar</h2>
                        <ul className="space-y-2.5">
                            {[...pendentes].sort((a, b) => b.id - a.id).map((r) => (
                                <li key={r.id}>
                                    <LinhaRomaneio record={r} estado={estadoParaMotorista(r, 'disponibilizado')} esperando onAbrir={() => open(r)} />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section className="space-y-2.5">
                    {pendentes.length > 0 && outros.length > 0 && <h2 className={patio.rotulo}>Outros romaneios</h2>}
                    {!carregado ? (
                        <div className="text-center py-6 text-patio-cinza"><i className="fa-solid fa-spinner fa-spin text-2xl" aria-hidden="true" /></div>
                    ) : records.length === 0 ? (
                        <div className="text-center py-8 text-patio-cinza space-y-2">
                            <i className="fa-solid fa-truck-ramp-box text-4xl" aria-hidden="true" />
                            <p className="text-[16px]">Nenhum romaneio neste aparelho.</p>
                            {!online && <p className="text-[14px] font-semibold text-red-700">Conecte-se à internet para buscar.</p>}
                        </div>
                    ) : (
                        <ul className="space-y-2.5">
                            {outros.map((r) => (
                                <li key={r.id}>
                                    <LinhaRomaneio record={r} estado={estadoParaMotorista(r, effectivePhase(r, reciboDe(r), actions), reciboDe(r))} onAbrir={() => open(r)} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {online && (
                    <button type="button" onClick={atualizar} disabled={buscando} className={`${botao('secundario', 'compacto')} w-full`}>
                        <i className={`fa-solid fa-rotate ${buscando ? 'fa-spin' : ''}`} aria-hidden="true" /> Atualizar agora
                    </button>
                )}

                <p className="text-[13px] text-patio-cinza">
                    Os dados são do aparelho. Sem internet, alterações e cancelamentos feitos pela gestão podem não ter chegado ainda. O aceite só vale depois de enviado ao servidor.
                </p>
            </div>
        </MobileLayout>
    );
}
