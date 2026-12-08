// resources/js/Pages/Mobile/Veiculos/Show.jsx
// -----------------------------------------------------------------------------
// Detalhe do veículo (visual "Pátio"): placa e leitura atual, ciclo aberto,
// ações (Abastecimento / Diário / Checklist / Defeito), consumo e pegada de
// carbono dos abastecimentos do motorista neste veículo e Preventivas.
// -----------------------------------------------------------------------------

import { useState, useEffect, useCallback, useContext, useMemo } from 'react';
import { Link, Head, usePage } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import db from '@/offline/db';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import abastecimentosRepo from '@/offline/repositories/abastecimentosRepo';
import useOpenCycles from '@/offline/hooks/useOpenCycles';
import { indicadoresCombustivel, formatarCo2, formatarConsumo } from '@/offline/indicadoresCombustivel';
import { parseDateFlex } from '@/utils/datetime';
import { baixarModelo } from '@/offline/repositories/defeitos3dRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { aquecerPagina } from '@/offline/warmupCache';

export default function VeiculoShow({ veiculoId }) {
    const { online } = useOnlineStatus();
    const { version, props } = usePage();
    const grants = useContext(GrantedModules);
    const podeApontarDefeito = allows(grants, 'frota.defeitos-3d', 'create');
    const podeVerAbastecimentos = allows(grants, 'frota.abastecimentos', 'list');
    const { openDiario } = useOpenCycles(props?.auth?.user?.id);
    const [data, setData] = useState(null);
    const [preventivas, setPreventivas] = useState([]);
    const [medicaoAtual, setMedicaoAtual] = useState(0);
    const [loading, setLoading] = useState(true);
    const [syncing, setSyncing] = useState(false);
    const [error, setError] = useState(null);

    const id = veiculoId || (typeof window !== 'undefined'
        ? window.location.pathname.split('/').pop()
        : null);

    // Abastecimentos do motorista neste veículo (do aparelho): último e consumo/CO₂.
    const abastecimentos = useLiveQuery(
        () => (id ? db.abastecimentos.where('veiculo_id').equals(Number(id)).toArray() : []),
        [id],
        [],
    );
    const combustivel = useMemo(() => indicadoresCombustivel(abastecimentos), [abastecimentos]);
    const ultimoAbastecimento = useMemo(() => abastecimentos
        .filter((a) => a._sync_status !== 'pending_delete' && !/^\s*arla\b/i.test(String(a.combustivel || '')))
        .sort((a, b) => (parseDateFlex(b.data)?.getTime() || 0) - (parseDateFlex(a.data)?.getTime() || 0))[0] || null,
    [abastecimentos]);
    useEffect(() => {
        if (online && podeVerAbastecimentos && id) abastecimentosRepo.syncByVeiculo(id).catch(() => {});
    }, [online, podeVerAbastecimentos, id]);

    const loadFromCache = useCallback(async () => {
        const cached = await veiculosRepo.find(id);
        if (cached?.veiculo) {
            const med = cached.veiculo.tipo_hr == 1
                ? Number(cached.veiculo.horimetro_atual || 0)
                : Number(cached.veiculo.quilometragem_atual || 0);
            setData(cached);
            setMedicaoAtual(med);
            setPreventivas(veiculosRepo.processarPreventivas(
                cached.veiculo,
                cached.preventivas_itens,
                cached.servicos_preventiva,
                med
            ));
        }
    }, [id]);

    const syncNow = useCallback(async () => {
        if (!online || !id) return;
        setSyncing(true);
        try {
            const fresh = await veiculosRepo.syncOne(id);
            const med = fresh.medicaoAtual ?? (fresh.veiculo?.tipo_hr == 1
                ? Number(fresh.veiculo?.horimetro_atual || 0)
                : Number(fresh.veiculo?.quilometragem_atual || 0));
            setData(fresh);
            setMedicaoAtual(med);
            setPreventivas(veiculosRepo.processarPreventivas(
                fresh.veiculo,
                fresh.preventivas_itens,
                fresh.servicos_preventiva,
                med
            ));
        } catch (err) {
            setError('Não foi possível sincronizar agora — exibindo dados em cache.');
        } finally {
            setSyncing(false);
        }
    }, [online, id]);

    useEffect(() => {
        (async () => {
            setLoading(true);
            await loadFromCache();
            setLoading(false);
            if (online) await syncNow();
        })();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [id]);

    // Com rede, já deixa o modelo 3D e a tela de defeitos guardados no celular:
    // assim o defeito pode ser apontado depois, no pátio ou na estrada, sem sinal.
    const modelo3dId = data?.veiculo?.modelo_3d_id;
    useEffect(() => {
        if (!online || !podeApontarDefeito || !id) return;
        if (modelo3dId) baixarModelo(modelo3dId).catch(() => {});
        aquecerPagina(`/mobile/veiculos/${id}/defeitos`, version).catch(() => {});
    }, [online, podeApontarDefeito, modelo3dId, id]); // eslint-disable-line react-hooks/exhaustive-deps

    if (loading) {
        return (
            <MobileLayout header="Carregando…">
                <div className="text-center py-12 text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-2xl mb-2" />
                </div>
            </MobileLayout>
        );
    }

    if (!data?.veiculo) {
        return (
            <MobileLayout header="Veículo não encontrado">
                <div className="p-4 text-center">
                    <i className="fa-solid fa-truck text-3xl mb-3 text-patio-claro" />
                    <p className="text-[15px]">Veículo não disponível no aparelho.</p>
                    {!online && (
                        <p className="text-[13px] mt-2 font-semibold text-red-700">
                            Conecte-se à internet e atualize a lista de veículos.
                        </p>
                    )}
                    <Link href="/mobile/veiculos" className="inline-flex items-center h-12 mt-4 px-5 bg-patio-ink text-white rounded-md font-bold">
                        Voltar para a lista
                    </Link>
                </div>
            </MobileLayout>
        );
    }

    const v = data.veiculo;
    const isMaquina = v.tipo_hr == 1;
    const baseImageUrl = '/imagens/veiculos';
    const cicloAqui = openDiario && Number(openDiario.veiculo_id) === Number(v.id) ? openDiario : null;
    const quandoUltimo = ultimoAbastecimento ? diaRelativo(ultimoAbastecimento.data) : null;

    const acoes = [
        podeVerAbastecimentos && {
            href: `/mobile/veiculos/${v.id}/abastecimentos`, icon: 'fa-gas-pump',
            label: 'Abastecer', info: 'Litros, valor e foto do cupom',
        },
        allows(grants, 'frota.diario', 'list') && {
            href: `/mobile/veiculos/${v.id}/diario-bordo`, icon: 'fa-book',
            label: 'Diário de bordo', info: 'Abrir ou fechar o ciclo',
        },
        allows(grants, 'frota.checklists', 'list') && {
            href: `/mobile/veiculos/${v.id}/checklist`, icon: 'fa-clipboard-check',
            label: 'Checklist', info: 'Inspeção do veículo',
        },
        podeApontarDefeito && {
            href: `/mobile/veiculos/${v.id}/defeitos`, icon: 'fa-triangle-exclamation',
            label: 'Apontar defeito',
            info: v.modelo_3d_id ? 'Toque na peça com defeito no modelo 3D' : 'Sem modelo 3D: registro só com a descrição',
        },
    ].filter(Boolean);

    return (
        <MobileLayout header={v.prefixo} backUrl="/mobile/veiculos">
            <Head title={`Veículo ${v.prefixo}`} />

            {/* Identificação: continua o cabeçalho preto */}
            <section className="bg-patio-ink text-white px-4 pb-5 pt-1 space-y-3">
                <div className="flex items-center gap-3">
                    {v.imagem && (
                        <img
                            src={`${baseImageUrl}/${v.id}/${v.imagem}`}
                            alt=""
                            className="w-[88px] h-[66px] object-cover rounded-md bg-[#262624] flex-shrink-0"
                            onError={(e) => { e.target.style.display = 'none'; }}
                        />
                    )}
                    <div className="flex-1 min-w-0 space-y-1.5">
                        <span className="inline-block px-2.5 py-1 border-2 border-patio-amarelo rounded text-patio-amarelo font-patio-cond text-[22px] font-bold tracking-wider leading-none">
                            {v.placa || v.nun_serie_chassi || 'Sem placa'}
                        </span>
                        <p className="text-[15px] text-patio-claro leading-snug">
                            {[v.marca, v.modelo].filter(Boolean).join(' ') || '—'}
                            {syncing && <i className="fa-solid fa-rotate fa-spin ml-2 text-xs" aria-label="Atualizando" />}
                        </p>
                    </div>
                </div>
                <div className="grid grid-cols-2 gap-2.5">
                    <div className="bg-[#262624] rounded-md px-3 py-2.5 min-w-0">
                        <p className="text-[12px] font-bold uppercase tracking-wider text-patio-claro">{isMaquina ? 'Horímetro atual' : 'KM atual'}</p>
                        <p className="font-patio-cond text-[26px] font-bold leading-tight truncate">{Number(medicaoAtual).toLocaleString('pt-BR')}</p>
                    </div>
                    <div className="bg-[#262624] rounded-md px-3 py-2.5 min-w-0">
                        <p className="text-[12px] font-bold uppercase tracking-wider text-patio-claro">Último abastec.</p>
                        <p className="font-patio-cond text-[26px] font-bold leading-tight truncate">
                            {ultimoAbastecimento
                                ? `${Number(ultimoAbastecimento.quantidade || 0).toLocaleString('pt-BR', { maximumFractionDigits: 0 })} L · ${quandoUltimo}`
                                : '—'}
                        </p>
                    </div>
                </div>
            </section>

            <div className="p-4 space-y-3">
                {error && (
                    <div className="bg-amber-50 border-2 border-amber-700 text-amber-900 rounded-lg p-3 text-[14px]">
                        <i className="fa-solid fa-triangle-exclamation mr-1" />
                        {error}
                    </div>
                )}

                {cicloAqui && (
                    <Link
                        href={allows(grants, 'frota.diario', 'edit')
                            ? `/mobile/veiculos/${v.id}/diario-bordo/${cicloAqui.id}/close`
                            : `/mobile/veiculos/${v.id}/diario-bordo`}
                        className="flex items-center gap-3 bg-patio-amarelo border-2 border-patio-ink rounded-lg px-3.5 py-3"
                    >
                        <span className="w-3 h-3 rounded-full bg-patio-ink flex-shrink-0" />
                        <span className="flex-1 text-[16px] font-bold">Diário de bordo aberto neste veículo</span>
                        <span className="font-patio-cond text-[20px] font-bold uppercase underline">
                            {allows(grants, 'frota.diario', 'edit') ? 'Fechar' : 'Ver'}
                        </span>
                    </Link>
                )}

                {acoes.map((a) => (
                    <Link
                        key={a.label}
                        href={a.href}
                        className="min-h-[76px] flex items-center gap-3.5 bg-white border-2 border-patio-ink rounded-lg px-3.5 py-3 active:bg-patio-amarelo"
                    >
                        <span className="w-12 h-12 flex-shrink-0 rounded-md bg-patio-ink text-patio-amarelo flex items-center justify-center">
                            <i className={`fa-solid ${a.icon} text-[22px]`} aria-hidden="true" />
                        </span>
                        <span className="flex-1 min-w-0">
                            <span className="block font-patio-cond text-[22px] font-bold uppercase leading-none">{a.label}</span>
                            <span className="block text-[14px] text-patio-cinza leading-snug mt-1">{a.info}</span>
                        </span>
                        <i className="fa-solid fa-chevron-right" aria-hidden="true" />
                    </Link>
                ))}

                {podeVerAbastecimentos && <ConsumoDoVeiculo r={combustivel} isMaquina={isMaquina} />}

                {/* Preventivas */}
                <section className="bg-white border-2 border-patio-ink rounded-lg p-4">
                    <h3 className="font-patio-cond text-[20px] font-bold uppercase leading-none mb-3 flex items-center gap-2">
                        <i className="fa-solid fa-wrench text-[16px]" aria-hidden="true" />
                        Preventivas
                    </h3>

                    {!online && (
                        <p className="text-[13px] text-patio-cinza mb-2">
                            Sem conexão: dados salvos no aparelho.
                        </p>
                    )}

                    {preventivas.length === 0 ? (
                        <p className="text-[14px] text-patio-cinza py-2">
                            Nenhuma preventiva cadastrada.
                        </p>
                    ) : (
                        <div className="space-y-2">
                            {preventivas.map((p, i) => (
                                <PreventivaCard
                                    key={i}
                                    prev={p}
                                    isMaquina={isMaquina}
                                    medAtual={medicaoAtual}
                                />
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </MobileLayout>
    );
}

function diaRelativo(data) {
    const d = parseDateFlex(data);
    if (!d) return '';
    const hoje = new Date();
    hoje.setHours(0, 0, 0, 0);
    const dia = new Date(d);
    dia.setHours(0, 0, 0, 0);
    const dias = Math.round((hoje - dia) / 86400000);
    if (dias <= 0) return 'hoje';
    if (dias === 1) return 'ontem';
    return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
}

// Consumo e pegada de carbono só com os abastecimentos que ESTE motorista fez
// no veículo (o app recebe só os dele).
function ConsumoDoVeiculo({ r, isMaquina }) {
    if (r.abastecimentos === 0) return null;
    const consumo = isMaquina ? r.litrosPorHora : r.kmPorLitro;
    const itens = [
        { valor: formatarConsumo(consumo), unidade: isMaquina ? 'L/h' : 'km/L', rotulo: 'consumo médio' },
        { valor: formatarCo2(r.co2Fossil), unidade: 'CO₂', rotulo: 'pegada de carbono', destaque: true },
        !isMaquina && r.kgCo2PorKm != null && { valor: r.kgCo2PorKm.toLocaleString('pt-BR', { maximumFractionDigits: 2 }), unidade: 'kg/km', rotulo: 'de CO₂ por km' },
        { valor: r.litros.toLocaleString('pt-BR', { maximumFractionDigits: 0 }), unidade: 'L', rotulo: 'abastecidos' },
    ].filter(Boolean);

    return (
        <section className="bg-white border-2 border-patio-ink rounded-lg p-4 space-y-3">
            <div>
                <h3 className="font-patio-cond text-[20px] font-bold uppercase leading-none">Seu consumo neste veículo</h3>
                <p className="text-[13px] text-patio-cinza mt-1">
                    {r.abastecimentos === 1 ? 'Com 1 abastecimento seu' : `Com ${r.abastecimentos} abastecimentos seus`}
                    {r.aguardandoEnvio > 0 && ` · ${r.aguardandoEnvio} ainda não ${r.aguardandoEnvio === 1 ? 'enviado entra' : 'enviados entram'} depois de sincronizar`}
                </p>
            </div>
            <div className="grid grid-cols-2 gap-3">
                {itens.map((c) => (
                    <div key={c.rotulo} className={`rounded-md p-3 min-w-0 ${c.destaque ? 'bg-patio-amarelo' : 'bg-patio-bg'}`}>
                        <p className="font-patio-cond text-[28px] font-bold leading-none truncate">
                            {c.valor}<span className="text-[16px] ml-1">{c.unidade}</span>
                        </p>
                        <p className="text-[13px] mt-1 text-[#45453F]">{c.rotulo}</p>
                    </div>
                ))}
            </div>
            {consumo == null && (
                <p className="text-[13px] text-patio-cinza">
                    O consumo aparece quando houver abastecimentos com {isMaquina ? 'horímetro' : 'KM'} informado.
                </p>
            )}
        </section>
    );
}

function PreventivaCard({ prev, isMaquina, medAtual }) {
    const vencido = prev.distancia < 0;
    const liberado = prev.liberado;
    return (
        <div className="border-t-4 rounded-lg bg-white shadow-sm p-3" style={{ borderTopColor: prev.cor }}>
            <div className="flex items-start justify-between mb-2">
                <div>
                    <p className="text-[10px] font-bold text-gray-500 uppercase">
                        Ciclo {prev.periodo.toLocaleString('pt-BR')} {isMaquina ? 'HR' : 'KM'}
                    </p>
                    <p className="text-lg font-bold" style={{ color: prev.cor }}>
                        {vencido ? 'Vencido' : liberado ? 'Próximo!' : prev.distancia.toLocaleString('pt-BR')}
                        {!vencido && !liberado && (
                            <span className="text-[10px] font-normal text-gray-500 ml-1">
                                {isMaquina ? 'hr faltantes' : 'km faltantes'}
                            </span>
                        )}
                    </p>
                </div>
                <div
                    className="w-9 h-9 rounded-full flex items-center justify-center"
                    style={{ backgroundColor: prev.cor + '20' }}
                >
                    <i className={`fa-solid ${vencido ? 'fa-triangle-exclamation' : liberado ? 'fa-check-double' : 'fa-wrench'} text-sm`} style={{ color: prev.cor }} />
                </div>
            </div>

            <div className="mb-2">
                <div className="h-1.5 bg-gray-100 rounded-full overflow-hidden">
                    <div className="h-full rounded-full" style={{ width: `${prev.progresso}%`, backgroundColor: prev.cor }} />
                </div>
                <div className="flex justify-between text-[10px] text-gray-500 mt-1">
                    <span>Atual: {Number(medAtual).toLocaleString('pt-BR')}</span>
                    <span>Target: {Number(prev.alvo).toLocaleString('pt-BR')}</span>
                </div>
            </div>

            <div className="border-t border-gray-100 pt-2 grid grid-cols-2 gap-1 text-[11px]">
                <div>
                    <span className="text-gray-500">Última: </span>
                    <span className="font-medium text-gray-700">{prev.dataUltima}</span>
                </div>
                <div>
                    <span className="text-gray-500">Vence: </span>
                    <span className="font-medium text-gray-700">{prev.dataVencimento}</span>
                </div>
            </div>

            {!liberado && prev.textoBloqueio && (
                <div className="mt-2 bg-gray-50 border border-gray-200 rounded text-[11px] text-gray-600 px-2 py-1.5 flex items-center justify-center gap-1.5">
                    <i className="fa-solid fa-lock text-gray-400" />
                    <span>{prev.textoBloqueio}</span>
                </div>
            )}
        </div>
    );
}
