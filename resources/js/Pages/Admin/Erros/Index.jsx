import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { safeLabel } from '@/utils/sanitize';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

export const ORIGENS = { servidor: 'Servidor', console: 'Tarefa do servidor', painel: 'Painel', mobile: 'App do motorista' };

const campo = 'w-full rounded-lg border-gray-300 p-2.5 text-sm shadow-sm focus:border-[#557bbb] focus:ring-[#557bbb]';

export default function Index({ erros, filtros, empresas, abertos, manter_dias }) {
    const [dados, setDados] = useState({
        situacao: filtros.situacao || 'aberto', origem: filtros.origem || '', empresa: filtros.empresa || '', busca: filtros.busca || '',
    });
    const mudar = (nome) => (e) => setDados({ ...dados, [nome]: e.target.value });
    const filtrar = (e) => {
        e.preventDefault();
        router.get(route('admin.erros.index'), Object.fromEntries(Object.entries(dados).filter(([, v]) => v !== '')), { preserveState: true });
    };

    return (
        <AuthenticatedLayout header="Erros do sistema">
            <Head title="Erros do sistema" />
            <div className="p-4 sm:p-6">
                <p className="mb-4 text-sm text-gray-600">
                    {abertos === 0 ? 'Nenhum erro em aberto.' : `${abertos} ${abertos === 1 ? 'erro em aberto' : 'erros em aberto'}.`}
                    {' '}O mesmo problema aparece uma vez só, com a contagem. Os registros são apagados depois de {manter_dias} dias.
                </p>

                <form onSubmit={filtrar} className="mb-6 grid grid-cols-1 gap-4 rounded-xl border border-gray-100 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
                    <label className="text-xs font-semibold text-gray-600">Situação
                        <select value={dados.situacao} onChange={mudar('situacao')} className={`mt-1 ${campo}`}>
                            <option value="aberto">Em aberto</option>
                            <option value="resolvido">Resolvidos</option>
                            <option value="todos">Todos</option>
                        </select>
                    </label>
                    <label className="text-xs font-semibold text-gray-600">Onde
                        <select value={dados.origem} onChange={mudar('origem')} className={`mt-1 ${campo}`}>
                            <option value="">Todos</option>
                            {Object.entries(ORIGENS).map(([valor, texto]) => <option key={valor} value={valor}>{texto}</option>)}
                        </select>
                    </label>
                    <label className="text-xs font-semibold text-gray-600">Empresa
                        <select value={dados.empresa} onChange={mudar('empresa')} className={`mt-1 ${campo}`}>
                            <option value="">Todas</option>
                            {empresas.map((e) => <option key={e.id} value={e.id}>{e.name}</option>)}
                        </select>
                    </label>
                    <label className="text-xs font-semibold text-gray-600">Texto, tela ou arquivo
                        <input type="search" maxLength={100} value={dados.busca} onChange={mudar('busca')} className={`mt-1 ${campo}`} />
                    </label>
                    <div className="flex items-end">
                        <button type="submit" className="w-full rounded-lg bg-[#557bbb] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#46689f]">Filtrar</button>
                    </div>
                </form>

                <section className="rounded-xl border border-gray-100 bg-white shadow-sm">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-gray-50 text-xs text-gray-500">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Erro</th>
                                    <th scope="col" className="px-5 py-3">Onde</th>
                                    <th scope="col" className="px-5 py-3 text-right">Vezes</th>
                                    <th scope="col" className="px-5 py-3">Última vez</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {erros.data.length === 0 && (
                                    <tr><td colSpan="4" className="px-5 py-10 text-center text-gray-500">Nenhum erro com estes filtros.</td></tr>
                                )}
                                {erros.data.map((e) => (
                                    <tr key={e.id}>
                                        <td className="min-w-[18rem] px-5 py-3">
                                            <Link href={route('admin.erros.show', e.id)} className="font-medium text-[#36609f] hover:underline [overflow-wrap:anywhere]">{e.mensagem}</Link>
                                            <p className="mt-0.5 text-xs text-gray-500 [overflow-wrap:anywhere]">
                                                {e.tipo}{e.tela ? `, em ${e.tela}` : ''}
                                                {e.situacao === 'resolvido' && <span className="ml-2 font-semibold text-green-800">Resolvido</span>}
                                                {e.situacao === 'aberto' && e.reaberto_em && <span className="ml-2 font-semibold text-amber-800">Voltou a acontecer</span>}
                                            </p>
                                        </td>
                                        <td className="whitespace-nowrap px-5 py-3 text-gray-600">{ORIGENS[e.origem]}</td>
                                        <td className="px-5 py-3 text-right tabular-nums text-gray-900">{e.total}</td>
                                        <td className="whitespace-nowrap px-5 py-3 text-gray-600">{e.ultimo_em}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {erros.links.length > 3 && (
                        <nav aria-label="Páginas" className="flex flex-wrap justify-center gap-1 border-t border-gray-100 px-5 py-4">
                            {erros.links.map((l, i) => (
                                <Link key={i} href={l.url || '#'} aria-current={l.active ? 'page' : undefined}
                                    className={`rounded border border-gray-200 px-3 py-1.5 text-sm ${l.active ? 'bg-[#557bbb] text-white' : 'bg-white text-gray-600'} ${l.url ? '' : 'pointer-events-none opacity-50'}`}
                                    dangerouslySetInnerHTML={safeLabel(l.label)} />
                            ))}
                        </nav>
                    )}
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
