import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ORIGENS } from './Index';

export default function Show({ erro, ocorrencias, manter_dias }) {
    const [salvando, setSalvando] = useState(false);
    const resolvido = erro.situacao === 'resolvido';
    const mudar = () => router.put(route('admin.erros.situacao', erro.id), { situacao: resolvido ? 'aberto' : 'resolvido' }, {
        preserveScroll: true, onStart: () => setSalvando(true), onFinish: () => setSalvando(false),
    });

    const fatos = [
        ['Onde', ORIGENS[erro.origem]],
        ['Tela', erro.tela],
        ['Tipo', erro.tipo],
        ['Arquivo', erro.arquivo],
        ['Vezes', erro.total],
        ['Primeira vez', erro.primeiro_em],
        ['Última vez', erro.ultimo_em],
        ['Voltou a acontecer', erro.reaberto_em],
        ['Resolvido', resolvido ? `${erro.resolvido_em}${erro.resolvido_por_nome ? `, por ${erro.resolvido_por_nome}` : ''}` : null],
    ].filter(([, valor]) => valor !== null && valor !== undefined);

    return (
        <AuthenticatedLayout header="Erros do sistema">
            <Head title={`Erro ${erro.id}`} />
            <div className="space-y-6 p-4 sm:p-6">
                <Link href={route('admin.erros.index')} className="text-sm font-medium text-[#36609f] hover:underline">Voltar para a lista</Link>

                <section className="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <h2 className="min-w-0 flex-1 text-lg font-semibold text-gray-900 [overflow-wrap:anywhere]">{erro.mensagem}</h2>
                        <button type="button" onClick={mudar} disabled={salvando}
                            className={`rounded-lg px-4 py-2.5 text-sm font-medium disabled:opacity-60 ${resolvido ? 'border border-gray-300 bg-white text-gray-800' : 'bg-[#557bbb] text-white hover:bg-[#46689f]'}`}>
                            {resolvido ? 'Reabrir' : 'Marcar como resolvido'}
                        </button>
                    </div>
                    <dl className="mt-5 grid grid-cols-1 gap-x-8 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        {fatos.map(([nome, valor]) => (
                            <div key={nome}>
                                <dt className="text-xs text-gray-500">{nome}</dt>
                                <dd className="text-gray-900 [overflow-wrap:anywhere]">{valor}</dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section className="rounded-xl border border-gray-100 bg-white shadow-sm">
                    <h3 className="border-b border-gray-100 px-5 py-4 font-semibold text-gray-900">Últimas ocorrências</h3>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-gray-50 text-xs text-gray-500">
                                <tr>{['Quando', 'Empresa', 'Usuário', 'Tela', 'Aparelho', 'Rede'].map((t) => <th key={t} scope="col" className="px-5 py-3">{t}</th>)}</tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {ocorrencias.length === 0 && <tr><td colSpan="6" className="px-5 py-8 text-center text-gray-500">As ocorrências passaram do prazo de {manter_dias} dias.</td></tr>}
                                {ocorrencias.map((o) => (
                                    <tr key={o.id} className="text-gray-700">
                                        <td className="whitespace-nowrap px-5 py-3">{o.ocorrido_em}</td>
                                        <td className="px-5 py-3">{o.empresa ?? 'Não se sabe'}</td>
                                        <td className="px-5 py-3">{o.usuario ?? 'Não se sabe'}</td>
                                        <td className="px-5 py-3 [overflow-wrap:anywhere]">{[o.metodo, o.tela].filter(Boolean).join(' ') || 'Não se aplica'}</td>
                                        <td className="px-5 py-3" title={o.versao || undefined}>{o.aparelho ?? 'Não se aplica'}</td>
                                        <td className="whitespace-nowrap px-5 py-3">{o.sem_rede ? 'Sem rede' : 'Com rede'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {erro.pilha && (
                    <section className="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                        <h3 className="mb-3 font-semibold text-gray-900">Caminho no código</h3>
                        <pre className="max-h-96 overflow-auto rounded-lg bg-gray-50 p-4 text-xs leading-5 text-gray-800">{erro.pilha}</pre>
                    </section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
