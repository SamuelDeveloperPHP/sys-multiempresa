import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useRef, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { BarChart, DoughnutChart } from '@/Components/Charts';
import '../../../css/fleet-dashboard.css';

const money = value => Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const number = value => Number(value || 0).toLocaleString('pt-BR');
const DEADLINES_PER_PAGE = 10;
const normalized = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const dateLabel = value => {
    if (!value) return '—';
    const [year, month, day] = String(value).slice(0, 10).split('-').map(Number);
    return new Date(year, month - 1, day).toLocaleDateString('pt-BR');
};
const statusColor = value => {
    const status = normalized(value);
    if (status === 'ativo') return '#00a183';
    if (status.includes('manutencao')) return '#d6a03b';
    if (status === 'inativo') return '#c96a62';
    return '#7191ba';
};
const within = (item, urgency) => {
    const days = Number(item.dias_restantes);
    if (urgency === 'overdue') return days < 0;
    if (urgency === 'week') return days >= 0 && days <= 7;
    if (urgency === 'month') return days > 7 && days <= 30;
    if (urgency === 'later') return days > 30;
    return true;
};
const daysLabel = days => {
    if (days < 0) return 'Vencido há ' + number(Math.abs(days)) + ' dias';
    if (days === 0) return 'Vence hoje';
    if (days === 1) return 'Vence amanhã';
    return 'Em ' + number(days) + ' dias';
};

function Indicator({ icon, title, value, description, tone = 'blue', onClick, href }) {
    const content = <>
        <div className="fd-indicator-heading"><span>{title}</span><i className={'fa-solid ' + icon} aria-hidden="true" /></div>
        <strong>{value}</strong>
        <span className="fd-indicator-detail">{description}</span>
    </>;
    if (href) return <Link href={href} className={'fd-indicator fd-' + tone}>{content}</Link>;
    if (onClick) return <button type="button" onClick={onClick} className={'fd-indicator fd-' + tone}>{content}</button>;
    return <article className={'fd-indicator fd-' + tone}>{content}</article>;
}

export default function Dashboard({ currentCompany = null, kpis = {}, vencimentos = [], charts = {}, referenceDate }) {
    const [urgency, setUrgency] = useState('all');
    const [type, setType] = useState('all');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [refreshing, setRefreshing] = useState(false);
    const table = useRef(null);
    const date = referenceDate || new Date().toLocaleDateString('en-CA');
    const currentMonth = Number(date.slice(5, 7)) - 1;
    const monthly = charts.custo_mensal || {};
    const costs = monthly.valores || [];
    const situations = charts.veiculos_por_situacao || [];
    const allocations = charts.veiculos_por_obra || [];
    const maintenance = charts.manutencoes_por_obra || [];
    const maintenanceVehicles = situations.filter(item => normalized(item.situacao).includes('manutencao')).reduce((sum, item) => sum + Number(item.total), 0);
    const overdue = vencimentos.filter(item => within(item, 'overdue')).length;
    const week = vencimentos.filter(item => within(item, 'week')).length;
    const month = vencimentos.filter(item => within(item, 'month')).length;
    const annualCost = costs.reduce((sum, value) => sum + Number(value), 0);
    const types = [...new Set(vencimentos.map(item => item.tipo))];
    const filtered = useMemo(() => vencimentos
        .filter(item => within(item, urgency))
        .filter(item => type === 'all' || item.tipo === type)
        .filter(item => normalized([item.prefixo, item.placa, item.obra, item.descricao, item.tipo].join(' ')).includes(normalized(search)))
        .sort((a, b) => Number(a.dias_restantes) - Number(b.dias_restantes)), [vencimentos, urgency, type, search]);
    const totalPages = Math.max(1, Math.ceil(filtered.length / DEADLINES_PER_PAGE));
    const currentPage = Math.min(page, totalPages);
    const pageStart = (currentPage - 1) * DEADLINES_PER_PAGE;
    const visibleDeadlines = filtered.slice(pageStart, pageStart + DEADLINES_PER_PAGE);

    const showAlerts = value => {
        setPage(1);
        setUrgency(value);
        setType('all');
        setSearch('');
        table.current?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'start' });
    };
    const refresh = () => router.reload({ preserveScroll: true, onStart: () => setRefreshing(true), onFinish: () => setRefreshing(false) });

    return (
        <AuthenticatedLayout header="Visão gerencial" theme="fleet">
            <Head title="Dashboard | Gestão de Frotas" />
            <div className="fleet-dashboard">
                <header className="fd-page-heading">
                    <div><p className="fd-eyebrow">Gestão de Frotas</p><h1>Informação para a próxima decisão.</h1><p>{currentCompany?.name || 'Selecione uma empresa para acompanhar a operação.'}</p></div>
                    <div className="fd-heading-actions"><span>Referência em {dateLabel(date)}</span><button type="button" onClick={refresh} disabled={refreshing} className="fd-button"><i className={'fa-solid fa-rotate-right ' + (refreshing ? 'fd-spin' : '')} aria-hidden="true" />{refreshing ? 'Atualizando…' : 'Atualizar dados'}</button></div>
                </header>
                {!currentCompany && <div className="fd-context-notice"><span>Defina a empresa da operação para consultar seus registros.</span><Link href={route('companies.select')}>Selecionar empresa →</Link></div>}

                <section className="fd-indicators" aria-label="Indicadores da frota">
                    <Indicator icon="fa-truck" title="Veículos cadastrados" value={number(kpis.veiculos)} description="Frota da empresa atual" href={route('admin.frota.veiculos.index')} />
                    <Indicator icon="fa-screwdriver-wrench" title="Veículos em manutenção" value={number(maintenanceVehicles)} description="Conforme situação do cadastro" tone="amber" href={route('admin.frota.veiculos.index', { situacao: 'Manutenção' })} />
                    <Indicator icon="fa-calendar-xmark" title="Vencimentos pendentes" value={number(overdue)} description="Registros com data vencida" tone={overdue ? 'red' : 'green'} onClick={() => showAlerts('overdue')} />
                    <Indicator icon="fa-coins" title={'Manutenção · ' + (monthly.meses?.[currentMonth] || 'mês atual')} value={money(costs[currentMonth])} description="Valor dos serviços executados no mês" />
                </section>

                <section className="fd-attention" aria-labelledby="fd-attention-title">
                    <div className="fd-section-heading"><div><h2 id="fd-attention-title">O que exige atenção</h2><p>Documentos, seguros e IPVA registrados no sistema.</p></div><span className="fd-tag">Até 60 dias de antecedência</span></div>
                    <div className="fd-alerts">
                        <button type="button" className="fd-alert fd-red" onClick={() => showAlerts('overdue')}><i className="fa-solid fa-circle-exclamation" aria-hidden="true" /><span><strong>{number(overdue)} vencidos</strong><span>Confira os registros e organize a regularização.</span></span><span aria-hidden="true">↗</span></button>
                        <button type="button" className="fd-alert fd-amber" onClick={() => showAlerts('week')}><i className="fa-regular fa-clock" aria-hidden="true" /><span><strong>{number(week)} até 7 dias</strong><span>Planeje os atendimentos mais próximos.</span></span><span aria-hidden="true">↗</span></button>
                        <button type="button" className="fd-alert fd-blue" onClick={() => showAlerts('month')}><i className="fa-regular fa-calendar" aria-hidden="true" /><span><strong>{number(month)} entre 8 e 30 dias</strong><span>Antecipe a conferência dos próximos vencimentos.</span></span><span aria-hidden="true">↗</span></button>
                    </div>
                </section>

                <div className="fd-charts">
                    <section className="fd-panel fd-cost-panel" aria-labelledby="fd-cost-title">
                        <div className="fd-section-heading"><div><h2 id="fd-cost-title">Custo de manutenção</h2><p>Serviços por data de execução · {monthly.ano || date.slice(0, 4)}</p></div><span className="fd-total"><small>Total no ano</small><strong>{money(annualCost)}</strong></span></div>
                        <div className="fd-chart" role="img" aria-label={'Custo mensal de manutenção. Total anual ' + money(annualCost)}>
                            <BarChart title="" labels={monthly.meses || []} values={costs} color="#1554be" colorGradient={['#3981df', '#1554be']} formatter={money} showDataLabels={false} yFormatter={value => Number(value).toLocaleString('pt-BR', { notation: 'compact', style: 'currency', currency: 'BRL', maximumFractionDigits: 1 })} />
                        </div>
                        <details className="fd-chart-details"><summary>Consultar valores mensais</summary><div className="fd-month-values">{(monthly.meses || []).map((label, index) => <div key={label}><span>{label}</span><strong>{money(costs[index])}</strong></div>)}</div></details>
                    </section>
                    <section className="fd-panel" aria-labelledby="fd-situation-title">
                        <div className="fd-section-heading"><div><h2 id="fd-situation-title">Situação da frota</h2><p>Distribuição conforme o cadastro dos veículos.</p></div></div>
                        <div className="fd-chart fd-situation-chart" role="img" aria-label={situations.map(item => item.situacao + ': ' + number(item.total)).join('. ') || 'Nenhum veículo cadastrado'}>
                            <DoughnutChart title="" labels={situations.map(item => item.situacao)} values={situations.map(item => item.total)} palette={situations.map(item => statusColor(item.situacao))} unit="veículos" centerLabel="Frota" />
                        </div>
                    </section>
                </div>

                <section className="fd-panel fd-deadlines" ref={table} aria-labelledby="fd-deadlines-title">
                    <div className="fd-section-heading"><div><h2 id="fd-deadlines-title">Agenda de vencimentos</h2><p>Prioridade pelos registros que vencem primeiro.</p></div><span className="fd-tag" aria-live="polite">{number(filtered.length)} registros</span></div>
                    <div className="fd-filters">
                        <label>Buscar veículo ou descrição<input type="search" value={search} onChange={event => { setSearch(event.target.value); setPage(1); }} placeholder="Prefixo, placa ou descrição" /></label>
                        <label>Prazo<select value={urgency} onChange={event => { setUrgency(event.target.value); setPage(1); }}><option value="all">Todos os prazos</option><option value="overdue">Vencidos</option><option value="week">Hoje até 7 dias</option><option value="month">Entre 8 e 30 dias</option><option value="later">Entre 31 e 60 dias</option></select></label>
                        <label>Tipo<select value={type} onChange={event => { setType(event.target.value); setPage(1); }}><option value="all">Todos os tipos</option>{types.map(value => <option key={value}>{value}</option>)}</select></label>
                        <button type="button" className="fd-clear" onClick={() => { setSearch(''); setType('all'); setUrgency('all'); setPage(1); }}>Limpar filtros</button>
                    </div>
                    <div className="fd-table-scroll" tabIndex="0" role="region" aria-label="Tabela de vencimentos">
                        <table className="fd-table"><thead><tr><th scope="col">Veículo</th><th scope="col">Documento / obrigação</th><th scope="col">Descrição</th><th scope="col">Filial vinculada</th><th scope="col">Vencimento</th><th scope="col">Prioridade</th></tr></thead>
                            <tbody>{visibleDeadlines.length ? visibleDeadlines.map((item, index) => <tr key={[item.tipo, item.veiculo_id, item.data_vencimento, pageStart + index].join('-')}>
                                <td><Link href={route('admin.frota.veiculos.show', item.veiculo_id)}>{item.prefixo || 'Ver veículo'}</Link><small>{item.placa || 'Placa não informada'}</small></td>
                                <td>{item.tipo}</td><td>{item.descricao || '—'}</td><td>{item.obra || '—'}</td><td>{dateLabel(item.data_vencimento)}</td>
                                <td><span className={'fd-status ' + (item.dias_restantes < 0 ? 'fd-red' : item.dias_restantes <= 7 ? 'fd-amber' : 'fd-blue')}>{daysLabel(Number(item.dias_restantes))}</span></td>
                            </tr>) : <tr><td colSpan="6" className="fd-empty">{vencimentos.length ? 'Nenhum registro corresponde aos filtros selecionados.' : 'Nenhum vencimento registrado nesta janela de acompanhamento.'}</td></tr>}</tbody>
                        </table>
                    </div>
                    <nav className="fd-pagination" aria-label="Paginação da agenda de vencimentos">
                        <span role="status">{filtered.length ? `${number(pageStart + 1)}–${number(pageStart + visibleDeadlines.length)} de ${number(filtered.length)} registros` : '0 registros'}</span>
                        <div>
                            <button type="button" className="fd-button" disabled={currentPage === 1} onClick={() => setPage(currentPage - 1)}>Anterior</button>
                            <span>Página {number(currentPage)} de {number(totalPages)}</span>
                            <button type="button" className="fd-button" disabled={currentPage === totalPages} onClick={() => setPage(currentPage + 1)}>Próxima</button>
                        </div>
                    </nav>
                </section>

                <div className="fd-charts">
                    <section className="fd-panel" aria-labelledby="fd-allocation-title">
                        <div className="fd-section-heading"><div><h2 id="fd-allocation-title">Distribuição dos veículos</h2><p>Até 12 filiais com maior quantidade de veículos.</p></div></div>
                        {allocations.length ? <ul className="fd-allocation">{allocations.map(item => <li key={item.obra}><div><span>{item.obra}</span><strong>{number(item.total)} veículos</strong></div><meter min="0" max={Math.max(...allocations.map(row => Number(row.total)), 1)} value={item.total} aria-label={item.obra + ': ' + item.total + ' veículos'} /></li>)}</ul> : <p className="fd-empty">Cadastre veículos e seus vínculos para acompanhar a distribuição.</p>}
                    </section>
                    <section className="fd-panel" aria-labelledby="fd-maintenance-title">
                        <div className="fd-section-heading"><div><h2 id="fd-maintenance-title">Manutenções por filial</h2><p>Até 10 filiais com mais serviços registrados, em todo o histórico.</p></div></div>
                        <div className="fd-table-scroll" tabIndex="0" role="region" aria-label="Serviços e custos por filial"><table className="fd-table"><thead><tr><th scope="col">Filial</th><th scope="col">Serviços</th><th scope="col">Custo registrado</th></tr></thead><tbody>{maintenance.length ? maintenance.map(item => <tr key={item.obra}><td>{item.obra}</td><td>{number(item.qtd)}</td><td>{money(item.custo)}</td></tr>) : <tr><td colSpan="3" className="fd-empty">Os serviços registrados aparecerão aqui.</td></tr>}</tbody></table></div>
                    </section>
                </div>
                <footer className="fd-context-summary"><span>Base cadastral da empresa atual</span><div><span><strong>{number(kpis.funcionarios)}</strong> funcionários</span><span><strong>{number(kpis.fornecedores)}</strong> fornecedores</span><span><strong>{number(kpis.empresas)}</strong> empresas vinculadas à sua conta</span></div></footer>
            </div>
        </AuthenticatedLayout>
    );
}
