// resources/js/Pages/Mobile/Dashboard/Index.jsx
// -----------------------------------------------------------------------------
// Início do motorista (visual "Pátio"): o que está em andamento, o que fazer
// agora e os números do período, inclusive consumo e pegada de carbono.
//
// Lê tudo do Dexie (offline-first). Os dados já vêm filtrados por usuário
// quando o sync online roda (backend filtra por id_user/user_create).
//
//   - Ciclo do diário de bordo aberto (tempo correndo) ou atalho para abrir
//   - 4 ações grandes: Abastecer, Diário, Checklist, Apontar defeito
//   - Período: Hoje | 7 dias | 30 dias | Tudo
//   - Números do período: abastecimentos, litros, horas, checklists
//   - Combustível e carbono: consumo médio (km/L e L/h), gasto, CO₂ fóssil
//     e kg de CO₂ por km (offline/indicadoresCombustivel.js)
//   - Atividades recentes
// -----------------------------------------------------------------------------

import { useMemo, useState, useEffect, useContext } from 'react';
import { Link, Head, usePage } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import db from '@/offline/db';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import useOpenCycles from '@/offline/hooks/useOpenCycles';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { ToggleSwitch } from '@/Components/Mobile/NetworkStatusBar';
import abastecimentosRepo from '@/offline/repositories/abastecimentosRepo';
import diarioBordoRepo from '@/offline/repositories/diarioBordoRepo';
import checklistsRepo from '@/offline/repositories/checklistsRepo';
import { indicadoresCombustivel, formatarCo2, formatarConsumo } from '@/offline/indicadoresCombustivel';
import { formatBRL } from '@/utils/numberInput';
import { formatMinutos, formatDate, parseDateFlex } from '@/utils/datetime';

// -----------------------------------------------------------------------------
// Períodos de filtro
// -----------------------------------------------------------------------------
const PERIODOS = [
    { key: 'hoje',    label: 'Hoje',    titulo: 'de hoje',            days: 0 },
    { key: 'semana',  label: '7 dias',  titulo: 'dos últimos 7 dias', days: 7 },
    { key: 'mes',     label: '30 dias', titulo: 'dos últimos 30 dias', days: 30 },
    { key: 'tudo',    label: 'Tudo',    titulo: 'de todo o período',  days: null },
];

function periodoStart(period) {
    if (period.days === null) return null;       // sem filtro
    const d = new Date();
    d.setHours(0, 0, 0, 0);
    if (period.days > 0) {
        d.setDate(d.getDate() - period.days);
    }
    return d;
}

function isInPeriod(dateStr, start) {
    if (!start) return true;
    const d = parseDateFlex(dateStr);
    if (!d) return false;
    return d.getTime() >= start.getTime();
}

const br = (n, casas = 0) => Number(n || 0).toLocaleString('pt-BR', { maximumFractionDigits: casas });

// -----------------------------------------------------------------------------
// Componente principal
// -----------------------------------------------------------------------------
export default function DashboardIndex() {
    const { auth } = usePage().props;
    const user = auth?.user || {};
    const grants = useContext(GrantedModules);
    const { online, deviceOffline, forcedOffline, setForcedOffline } = useOnlineStatus();
    const { openDiario } = useOpenCycles(user.id);
    const [periodKey, setPeriodKey] = useState('semana');
    const [syncing, setSyncing] = useState(false);

    const period = PERIODOS.find((p) => p.key === periodKey) || PERIODOS[1];
    const start = useMemo(() => periodoStart(period), [period]);

    // ---- Sincronização ao abrir (quando online) ----
    useEffect(() => {
        (async () => {
            if (!online) return;
            setSyncing(true);
            try {
                await Promise.allSettled([
                    abastecimentosRepo.syncAllRecent(),
                    diarioBordoRepo.syncAllRecent(),
                    checklistsRepo.syncAllRecentServicos(),
                ]);
            } finally {
                setSyncing(false);
            }
        })();
    }, [online]);

    // ---- Live queries (reativas via Dexie) ----
    const abastecimentos = useLiveQuery(() => db.abastecimentos.toArray(), [], []);
    const diarios = useLiveQuery(() => db.diario_bordo.toArray(), [], []);
    const checklists = useLiveQuery(() => db.checklist_servicos.toArray(), [], []);

    // ---- Filtra pelo período ----
    const abFiltered  = useMemo(() => abastecimentos.filter(r => isInPeriod(r.data || r.data_abastecimento, start)), [abastecimentos, start]);
    const diFiltered  = useMemo(() => diarios.filter(r => isInPeriod(r.data || r.data_cadastro, start)), [diarios, start]);
    const chFiltered  = useMemo(() => checklists.filter(r => isInPeriod(r.data || r.data_execucao, start)), [checklists, start]);

    // ---- Números ----
    const combustivel = useMemo(() => indicadoresCombustivel(abFiltered), [abFiltered]);
    const minutosTrabalhados = useMemo(
        () => diFiltered.reduce((sum, r) => sum + (Number(r.horas_trabalhadas_minutos) || 0), 0),
        [diFiltered],
    );

    // ---- Timeline (últimas 10 atividades misturadas) ----
    const timeline = useMemo(() => {
        const all = [
            ...abFiltered.map(r => ({
                kind: 'abastecimento',
                id: r.id || r._local_id,
                veiculo_id: r.veiculo_id,
                date: r.data || r.data_abastecimento,
                title: `Abastecimento · ${br(r.quantidade, 1)} L`,
                subtitle: r.fornecedor || r.combustivel || '',
                amount: r.valor_total,
                icon: 'fa-gas-pump',
            })),
            ...diFiltered.map(r => ({
                kind: 'diario',
                id: r.id || r._local_id,
                veiculo_id: r.veiculo_id,
                date: r.data || r.data_cadastro,
                title: r.ciclo_status === 'ABERTO' ? 'Diário aberto' : 'Diário fechado',
                subtitle: r.descricao_atividade || '',
                icon: 'fa-book',
            })),
            ...chFiltered.map(r => ({
                kind: 'checklist',
                id: r.id || r._local_id,
                veiculo_id: r.veiculo_id,
                date: r.data || r.data_execucao,
                title: 'Checklist',
                subtitle: r.template_nome || '',
                icon: 'fa-clipboard-check',
            })),
        ];
        return all
            .filter(item => item.date)
            .sort((a, b) => (parseDateFlex(b.date)?.getTime() || 0) - (parseDateFlex(a.date)?.getTime() || 0))
            .slice(0, 10);
    }, [abFiltered, diFiltered, chFiltered]);

    const primeiroNome = (user.name || 'Motorista').split(' ')[0];

    return (
        <MobileLayout header={`Olá, ${primeiroNome}`} hideCyclesBanner hideBack>
            <Head title="Início" />

            <div className="p-4 space-y-4">
                <CicloDoDiario
                    diario={openDiario}
                    podeVer={allows(grants, 'frota.diario', 'list')}
                    podeFechar={allows(grants, 'frota.diario', 'edit')}
                    podeAbrir={allows(grants, 'frota.diario', 'create')}
                />

                <AcoesRapidas grants={grants} veiculoId={openDiario?.veiculo_id} />

                {/* Período */}
                <div role="group" aria-label="Período" className="grid grid-cols-4 gap-2">
                    {PERIODOS.map((p) => (
                        <button
                            key={p.key}
                            type="button"
                            aria-pressed={periodKey === p.key}
                            onClick={() => setPeriodKey(p.key)}
                            className={`h-11 rounded-md border-2 border-patio-ink text-[14px] font-bold ${
                                periodKey === p.key ? 'bg-patio-ink text-white' : 'bg-white text-patio-ink'
                            }`}
                        >
                            {p.label}
                        </button>
                    ))}
                </div>

                {/* Números do período */}
                <section className="bg-patio-painel rounded-lg p-4">
                    <div className="flex items-center justify-between mb-3">
                        <h2 className="text-[12px] font-bold uppercase tracking-wider text-[#45453F]">Seus números {period.titulo}</h2>
                        {syncing && <i className="fa-solid fa-rotate fa-spin text-patio-cinza text-sm" aria-label="Atualizando" />}
                    </div>
                    <div className="grid grid-cols-2 gap-x-4 gap-y-3">
                        <Numero href="/mobile/abastecimentos" valor={br(abFiltered.length)} rotulo="abastecimentos" />
                        <Numero href="/mobile/abastecimentos" valor={`${br(combustivel.litros)} L`} rotulo="de combustível" />
                        <Numero href="/mobile/diario-bordo" valor={minutosTrabalhados > 0 ? formatMinutos(minutosTrabalhados) : '0h'} rotulo="trabalhadas no diário" />
                        <Numero href="/mobile/checklists" valor={br(chFiltered.length)} rotulo="checklists" />
                    </div>
                </section>

                <CombustivelECarbono r={combustivel} />

                {/* Modo offline */}
                <div className={`rounded-lg p-3.5 border-2 flex items-center gap-3 ${
                    forcedOffline ? 'bg-patio-painel border-patio-ink' : 'bg-white border-patio-ink'
                }`}>
                    <span className="w-11 h-11 flex items-center justify-center rounded-md bg-patio-ink text-patio-amarelo flex-shrink-0">
                        <i className={`fa-solid ${forcedOffline ? 'fa-plane' : 'fa-wifi'}`} />
                    </span>
                    <div className="flex-1 min-w-0">
                        <p className="text-[15px] font-bold">Trabalhar offline</p>
                        <p className="text-[13px] text-patio-cinza leading-snug">
                            {forcedOffline
                                ? 'Internet ignorada: usando só os dados do aparelho.'
                                : deviceOffline
                                    ? 'Sem conexão agora: o app já está usando os dados do aparelho.'
                                    : 'Ative para o app parar de usar a internet (economiza dados e bateria).'}
                        </p>
                    </div>
                    <ToggleSwitch
                        value={forcedOffline}
                        onChange={() => setForcedOffline(!forcedOffline)}
                        ariaLabel="Trabalhar offline"
                    />
                </div>

                {/* Atividades recentes */}
                <section className="bg-white border-2 border-patio-ink rounded-lg p-4">
                    <h2 className="font-patio-cond text-[20px] font-bold uppercase leading-none mb-3">Atividades recentes</h2>
                    {timeline.length === 0 ? (
                        <p className="text-[14px] text-patio-cinza py-4 text-center">Sem atividades neste período.</p>
                    ) : (
                        <ul className="divide-y divide-patio-painel">
                            {timeline.map((item) => (
                                <TimelineItem key={`${item.kind}-${item.id}`} item={item} />
                            ))}
                        </ul>
                    )}
                </section>

                <p className="text-[12px] text-patio-cinza text-center">
                    {online ? 'Os números usam o que está salvo no aparelho e são atualizados ao abrir.' : 'Sem conexão: números com o que está salvo no aparelho.'}
                </p>
            </div>
        </MobileLayout>
    );
}

// -----------------------------------------------------------------------------
// Ciclo do diário de bordo
// -----------------------------------------------------------------------------
function tempoDesde(inicio, agora) {
    const d = parseDateFlex(inicio);
    if (!d) return null;
    const min = Math.max(0, Math.floor((agora - d.getTime()) / 60000));
    return min < 60 ? `${min}min` : `${Math.floor(min / 60)}h ${String(min % 60).padStart(2, '0')}min`;
}

function CicloDoDiario({ diario, podeVer, podeFechar, podeAbrir }) {
    const [agora, setAgora] = useState(() => Date.now());
    useEffect(() => {
        if (!diario) return undefined;
        const t = setInterval(() => setAgora(Date.now()), 30000);
        return () => clearInterval(t);
    }, [diario]);

    if (!podeVer) return null;

    if (!diario) {
        return (
            <section className="bg-white border-2 border-patio-ink rounded-lg p-4 flex items-center gap-3">
                <span className="w-2.5 h-2.5 rounded-full bg-patio-claro flex-shrink-0" />
                <p className="flex-1 text-[15px] font-semibold">Nenhum diário de bordo aberto.</p>
                {podeAbrir && (
                    <Link href="/mobile/veiculos" className="h-11 px-3 flex items-center rounded-md bg-patio-ink text-white font-patio-cond text-[18px] font-bold uppercase">
                        Abrir
                    </Link>
                )}
            </section>
        );
    }

    const inicio = diario.horario_inicial || diario.data;
    const decorrido = tempoDesde(inicio, agora);
    const hora = parseDateFlex(inicio)?.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    const leitura = diario.km_inicial ?? diario.hr_inicial;
    const detalhes = [
        diario.prefixo,
        hora && `desde ${hora}`,
        leitura != null && `${diario.km_inicial != null ? 'KM' : 'Horímetro'} inicial ${br(leitura)}`,
    ].filter(Boolean).join(' · ');

    return (
        <section className="bg-white border-2 border-patio-ink rounded-lg p-4 space-y-1.5">
            <p className="text-[12px] font-bold uppercase tracking-wider flex items-center gap-2">
                <span className="w-2.5 h-2.5 rounded-full bg-[#1E8E3E]" />
                Diário de bordo · ciclo aberto
            </p>
            <p className="font-patio-cond text-[48px] font-bold leading-none">{decorrido || 'Em andamento'}</p>
            <p className="text-[15px] text-patio-cinza">{detalhes}</p>
            <Link
                href={podeFechar
                    ? `/mobile/veiculos/${diario.veiculo_id}/diario-bordo/${diario.id}/close`
                    : `/mobile/veiculos/${diario.veiculo_id}/diario-bordo`}
                className="mt-2 h-[54px] rounded-md bg-patio-ink text-white flex items-center justify-center gap-2.5 font-patio-cond text-[22px] font-bold uppercase tracking-wide"
            >
                <i className={`fa-solid ${podeFechar ? 'fa-stop' : 'fa-book'} text-patio-amarelo text-[18px]`} />
                {podeFechar ? 'Fechar ciclo' : 'Ver diário'}
            </Link>
        </section>
    );
}

// -----------------------------------------------------------------------------
// As 4 ações do dia a dia. Com diário aberto, vão direto para o veículo do
// diário; sem ele, para a escolha do veículo.
// -----------------------------------------------------------------------------
function AcoesRapidas({ grants, veiculoId }) {
    const vid = veiculoId;
    const escolher = '/mobile/veiculos';
    const acoes = [
        allows(grants, 'frota.abastecimentos', 'create') && {
            label: 'Abastecer', icon: 'fa-gas-pump',
            href: vid ? `/mobile/veiculos/${vid}/abastecimentos/criar` : escolher,
        },
        allows(grants, 'frota.diario', 'list') && {
            label: 'Diário de bordo', icon: 'fa-book',
            href: vid ? `/mobile/veiculos/${vid}/diario-bordo` : '/mobile/diario-bordo',
        },
        (allows(grants, 'frota.checklists', 'list') || allows(grants, 'frota.checklist-execucoes', 'list')) && {
            label: 'Checklist', icon: 'fa-clipboard-check',
            href: vid && allows(grants, 'frota.checklists', 'list') ? `/mobile/veiculos/${vid}/checklist`
                : allows(grants, 'frota.checklist-execucoes', 'list') ? '/mobile/checklists' : escolher,
        },
        allows(grants, 'frota.defeitos-3d', 'create') && {
            label: 'Apontar defeito', icon: 'fa-triangle-exclamation',
            href: vid ? `/mobile/veiculos/${vid}/defeitos` : escolher,
        },
    ].filter(Boolean);

    if (acoes.length === 0) return null;

    return (
        <section className="space-y-2.5">
            <h2 className="font-patio-cond text-[20px] font-bold uppercase leading-none pt-1">O que vai fazer agora?</h2>
            <div className="grid grid-cols-2 gap-3">
                {acoes.map((a) => (
                    <Link
                        key={a.label}
                        href={a.href}
                        className="h-[104px] bg-white border-2 border-patio-ink rounded-lg px-3.5 py-3 flex flex-col justify-between active:bg-patio-amarelo"
                    >
                        <i className={`fa-solid ${a.icon} text-[28px]`} aria-hidden="true" />
                        <span className="font-patio-cond text-[20px] font-bold uppercase leading-none">{a.label}</span>
                    </Link>
                ))}
            </div>
            {!vid && (
                <p className="text-[13px] text-patio-cinza">Sem diário aberto, você escolhe o veículo antes.</p>
            )}
        </section>
    );
}

function Numero({ href, valor, rotulo }) {
    return (
        <Link href={href} className="block min-w-0">
            <p className="font-patio-cond text-[32px] font-bold leading-none truncate">{valor}</p>
            <p className="text-[13px] text-[#45453F] mt-0.5">{rotulo}</p>
        </Link>
    );
}

// -----------------------------------------------------------------------------
// Consumo de combustível e pegada de carbono do período
// -----------------------------------------------------------------------------
function CombustivelECarbono({ r }) {
    const temConsumo = r.kmPorLitro != null || r.litrosPorHora != null;
    const cards = [
        r.kmPorLitro != null && { valor: formatarConsumo(r.kmPorLitro), unidade: 'km/L', rotulo: `consumo médio em ${br(r.km)} km` },
        r.litrosPorHora != null && { valor: formatarConsumo(r.litrosPorHora), unidade: 'L/h', rotulo: `consumo das máquinas em ${br(r.horas, 1)} h` },
        !temConsumo && { valor: '—', unidade: 'km/L', rotulo: 'consumo médio: faltam leituras de km ou horímetro' },
        { valor: `R$ ${br(r.gasto)}`, unidade: '', rotulo: `gastos em ${br(r.litros)} L` },
        { valor: formatarCo2(r.co2Fossil), unidade: 'CO₂', rotulo: 'pegada de carbono (CO₂ fóssil)', destaque: true },
        r.kgCo2PorKm != null && { valor: br(r.kgCo2PorKm, 2), unidade: 'kg/km', rotulo: 'de CO₂ por km rodado' },
    ].filter(Boolean);

    return (
        <section className="bg-white border-2 border-patio-ink rounded-lg p-4 space-y-3">
            <div className="flex items-center gap-2.5">
                <span className="w-10 h-10 flex items-center justify-center rounded-md bg-patio-ink text-patio-amarelo flex-shrink-0">
                    <i className="fa-solid fa-leaf" aria-hidden="true" />
                </span>
                <h2 className="font-patio-cond text-[20px] font-bold uppercase leading-none">Combustível e carbono</h2>
            </div>

            {r.abastecimentos === 0 ? (
                <p className="text-[14px] text-patio-cinza">Sem abastecimentos neste período.</p>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-3">
                        {cards.map((c, i) => (
                            <div
                                key={c.rotulo}
                                // Número ímpar de cartões: o último ocupa a linha inteira, sem buraco ao lado.
                                className={`rounded-md p-3 min-w-0 ${c.destaque ? 'bg-patio-amarelo' : 'bg-patio-bg'} ${cards.length % 2 === 1 && i === cards.length - 1 ? 'col-span-2' : ''}`}
                            >
                                <p className="font-patio-cond text-[28px] font-bold leading-none truncate">
                                    {c.valor}
                                    {c.unidade && <span className="text-[16px] ml-1">{c.unidade}</span>}
                                </p>
                                <p className="text-[13px] leading-snug mt-1 text-[#45453F]">{c.rotulo}</p>
                            </div>
                        ))}
                    </div>

                    {r.co2Biogenico > 0 && (
                        <p className="text-[13px] text-[#45453F]">
                            Mais {formatarCo2(r.co2Biogenico)} de CO₂ biogênico, do etanol e do biodiesel da mistura (fica de fora da pegada).
                        </p>
                    )}
                    {r.aguardandoEnvio > 0 && (
                        <p className="text-[13px] font-semibold text-amber-800">
                            <i className="fa-solid fa-cloud-arrow-up mr-1" />
                            {r.aguardandoEnvio === 1 ? '1 abastecimento ainda não enviado entra' : `${r.aguardandoEnvio} abastecimentos ainda não enviados entram`} no consumo e no CO₂ depois de sincronizar.
                        </p>
                    )}
                    {r.semCalculo > 0 && (
                        <p className="text-[13px] text-[#45453F]">
                            {r.semCalculo === 1 ? '1 abastecimento' : `${r.semCalculo} abastecimentos`} sem fator de emissão (ex.: GNV) não {r.semCalculo === 1 ? 'entra' : 'entram'} no CO₂.
                        </p>
                    )}
                </>
            )}

            <p className="text-[12px] text-patio-cinza leading-snug">
                CO₂ da queima do combustível, com os fatores do inventário do MMA e a mistura de biocombustível da ANP na data de cada abastecimento. O consumo conta só abastecimentos com leitura de km ou horímetro.
            </p>
        </section>
    );
}

// -----------------------------------------------------------------------------
// Item da timeline
// -----------------------------------------------------------------------------
function TimelineItem({ item }) {
    const linkMap = {
        abastecimento: `/mobile/veiculos/${item.veiculo_id}/abastecimentos`,
        diario:        `/mobile/veiculos/${item.veiculo_id}/diario-bordo`,
        checklist:     `/mobile/veiculos/${item.veiculo_id}/checklist`,
    };

    return (
        <li>
            <Link href={linkMap[item.kind] || '#'} className="flex items-center gap-3 py-2.5">
                <span className="w-10 h-10 flex items-center justify-center rounded-md bg-patio-ink text-patio-amarelo flex-shrink-0">
                    <i className={`fa-solid ${item.icon} text-sm`} aria-hidden="true" />
                </span>
                <span className="flex-1 min-w-0">
                    <span className="block text-[15px] font-bold truncate">{item.title}</span>
                    {item.subtitle && <span className="block text-[13px] text-patio-cinza truncate">{item.subtitle}</span>}
                </span>
                <span className="text-right flex-shrink-0">
                    <span className="block text-[12px] text-patio-cinza">{formatDate(item.date)}</span>
                    {item.amount != null && <span className="block text-[13px] font-bold">{formatBRL(item.amount)}</span>}
                </span>
            </Link>
        </li>
    );
}
