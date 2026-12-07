import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/FleetRecordsLayout';
import MovementRouteMap from '@/Components/Frota/MovementRouteMap';
import { addressText } from './movement-address';
import { safeLabel } from '@/utils/sanitize';

const date = value => value ? new Date(String(value).slice(0, 10) + 'T12:00:00').toLocaleDateString('pt-BR') : '—';

export default function MovimentacoesShow({ veiculo, locacoes, mapSettings = {} }) {
    const [selectedId, setSelectedId] = useState(locacoes.data[0]?.id);
    const selected = locacoes.data.find(item => item.id === selectedId) || locacoes.data[0];
    return <AuthenticatedLayout header="Movimentações do veículo">
        <Head title={`Movimentações — ${veiculo.prefixo}`} />
        <div className="p-4 sm:p-6 space-y-6 max-w-[1520px] mx-auto">
            <Link href={route('admin.frota.locacoes.index')} className="inline-flex text-[#1554be]">← Todas as movimentações</Link>
            <header className="flex flex-wrap items-center justify-between gap-4"><div><h1>Movimentações · {veiculo.prefixo}</h1><p className="mt-2 text-[#5e7594]">{veiculo.placa} · {[veiculo.marca, veiculo.modelo].filter(Boolean).join(' ')} · Histórico de origem e destino</p></div><Link href={route('admin.frota.locacoes.create')} className="fr-primary">Nova movimentação</Link></header>
            {selected && <section className="bg-white border border-[#dce6f4] rounded-lg p-5 space-y-5" aria-label="Trajeto selecionado">
                <div className="flex flex-wrap items-start justify-between gap-4"><div><h2>Trajeto da movimentação #{selected.id}</h2><p className="text-[#5e7594] mt-1">{date(selected.data_inicio)} · {selected.data_fim ? 'Encerrada em ' + date(selected.data_fim) : 'Em andamento'}</p></div><Link className="vd-button border rounded-md px-4 py-2 text-[#1554be]" href={route('admin.frota.locacoes.edit', selected.id)}>Editar movimentação</Link></div>
                <dl className="grid sm:grid-cols-2 gap-5"><div><dt className="font-semibold text-[#1554be]">A · Origem</dt><dd className="mt-1">{addressText(selected.origem_endereco)}</dd><dd className="text-[#5e7594] text-sm">{selected.obra_origem?.nome_fantasia || 'Sem filial vinculada'}</dd></div><div><dt className="font-semibold text-[#00856f]">B · Destino</dt><dd className="mt-1">{addressText(selected.destino_endereco)}</dd><dd className="text-[#5e7594] text-sm">{selected.obra_destino?.nome_fantasia || 'Sem filial vinculada'}</dd></div></dl>
                <MovementRouteMap origin={selected.origem_endereco} destination={selected.destino_endereco} routeData={selected.rota} settings={mapSettings} />
                {!selected.rota && <p className="text-[#5e7594] text-sm">Esta movimentação não tem rota calculada. Edite o registro para localizar os endereços e calcular o trajeto.</p>}
            </section>}
            <section className="bg-white border border-[#dce6f4] rounded-lg overflow-hidden">
                <div className="overflow-x-auto"><table className="w-full"><thead><tr>{['Origem', 'Destino', 'Condutor', 'Início', 'Encerramento', 'Ações'].map(title => <th key={title} className="px-4 py-3 text-left">{title}</th>)}</tr></thead><tbody className="divide-y">{locacoes.data.map(item => <tr key={item.id} className={item.id === selected?.id ? 'bg-blue-50' : 'hover:bg-slate-50'}>
                    <td className="px-4 py-3 min-w-[220px]">{addressText(item.origem_endereco)}<small className="block text-[#5e7594]">{item.obra_origem?.nome_fantasia}</small></td><td className="px-4 py-3 min-w-[220px]">{addressText(item.destino_endereco)}<small className="block text-[#5e7594]">{item.obra_destino?.nome_fantasia}</small></td><td className="px-4 py-3">{item.funcionario?.nome || item.funcionario_destino?.nome || 'Não informado'}</td><td className="px-4 py-3 whitespace-nowrap">{date(item.data_inicio)}</td><td className="px-4 py-3 whitespace-nowrap">{item.data_fim ? date(item.data_fim) : 'Em andamento'}</td>
                    <td className="px-4 py-3"><div className="flex gap-3 items-center"><button type="button" className="text-[#1554be] underline whitespace-nowrap" aria-pressed={item.id === selected?.id} onClick={() => setSelectedId(item.id)}>Ver trajeto</button><Link className="text-[#1554be] underline" href={route('admin.frota.locacoes.edit', item.id)}>Editar</Link><button type="button" className="text-red-700 underline" onClick={() => { if (confirm('Remover esta movimentação?')) router.delete(route('admin.frota.locacoes.destroy', item.id)); }}>Excluir</button></div></td>
                </tr>)}{!locacoes.data.length && <tr><td colSpan="6" className="p-8 text-center text-[#5e7594]">Nenhuma movimentação registrada para este veículo.</td></tr>}</tbody></table></div>
                <nav className="flex flex-wrap items-center justify-between gap-4 p-4 border-t" aria-label="Páginas do histórico"><span>{locacoes.total} registro(s) · 10 por página</span><div className="flex gap-2">{locacoes.links.map((link, i) => link.url ? <Link key={i} href={link.url} className={`border rounded px-3 py-2 ${link.active ? 'bg-[#1554be] text-white' : ''}`} aria-current={link.active ? 'page' : undefined} dangerouslySetInnerHTML={safeLabel(link.label)} /> : <span key={i} className="border rounded px-3 py-2 opacity-40" dangerouslySetInnerHTML={safeLabel(link.label)} />)}</div></nav>
            </section>
        </div>
    </AuthenticatedLayout>;
}
