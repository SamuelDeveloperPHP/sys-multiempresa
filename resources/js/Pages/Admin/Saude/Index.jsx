import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

// Cor nunca é o único sinal: cada situação tem ícone e texto.
const SITUACOES = {
    ok: { texto: 'Em ordem', icone: 'fa-solid fa-circle-check', etiqueta: 'bg-green-50 text-green-800 border-green-200' },
    atencao: { texto: 'Atenção', icone: 'fa-solid fa-triangle-exclamation', etiqueta: 'bg-amber-50 text-amber-900 border-amber-200' },
    critico: { texto: 'Crítico', icone: 'fa-solid fa-circle-xmark', etiqueta: 'bg-red-50 text-red-800 border-red-200' },
    desligado: { texto: 'Desligado', icone: 'fa-solid fa-circle-minus', etiqueta: 'bg-gray-50 text-gray-600 border-gray-200' },
};

const GERAL = {
    ok: 'O sistema está funcionando bem.',
    atencao: 'O sistema funciona, mas há pontos a acertar.',
    critico: 'Há problema que precisa de ação agora.',
};

const ORDEM = { critico: 0, atencao: 1, ok: 2, desligado: 3 };

function Etiqueta({ situacao, texto }) {
    const s = SITUACOES[situacao] ?? SITUACOES.desligado;
    return (
        <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold ${s.etiqueta}`}>
            <i className={s.icone} aria-hidden="true" />
            {texto ?? s.texto}
        </span>
    );
}

export default function Index({ geral, itens, tarefas, verificado_em, monitor_externo }) {
    const [verificando, setVerificando] = useState(false);
    const ordenados = [...itens].sort((a, b) => ORDEM[a.situacao] - ORDEM[b.situacao]);

    const verificar = () => router.reload({
        onStart: () => setVerificando(true),
        onFinish: () => setVerificando(false),
    });

    return (
        <AuthenticatedLayout header="Saúde do sistema">
            <Head title="Saúde do sistema" />

            <div className="p-4 sm:p-6">
                <section className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                    <div>
                        <Etiqueta situacao={geral} />
                        <h2 className="mt-2 text-lg font-semibold text-gray-900">{GERAL[geral]}</h2>
                        <p className="text-sm text-gray-500" role="status">
                            {verificando ? 'Verificando…' : `Verificado em ${verificado_em} (horário de Brasília).`}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={verificar}
                        disabled={verificando}
                        className="rounded-lg bg-[#557bbb] px-4 py-2.5 text-sm font-medium text-white hover:bg-[#46689f] disabled:opacity-60"
                    >
                        Verificar de novo
                    </button>
                </section>

                <section aria-label="Verificações" className="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                    {ordenados.map((item) => (
                        <article key={item.id} className="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                            <div className="flex items-start justify-between gap-3">
                                <h3 className="font-semibold text-gray-900">{item.titulo}</h3>
                                <Etiqueta situacao={item.situacao} />
                            </div>
                            <p className="mt-2 text-sm text-gray-700">{item.resumo}</p>
                            {item.detalhes.length > 0 && (
                                <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-600 [overflow-wrap:anywhere]">
                                    {item.detalhes.map((detalhe) => <li key={detalhe}>{detalhe}</li>)}
                                </ul>
                            )}
                            {item.acao && (
                                <p className="mt-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-800 [overflow-wrap:anywhere]">
                                    <strong>O que fazer: </strong>{item.acao}
                                </p>
                            )}
                            {item.desde && ['critico', 'atencao'].includes(item.situacao) && (
                                <p className="mt-2 text-xs text-gray-500">Assim desde {item.desde}.</p>
                            )}
                        </article>
                    ))}
                </section>

                <section className="rounded-xl border border-gray-100 bg-white shadow-sm">
                    <h3 className="border-b border-gray-100 px-5 py-4 font-semibold text-gray-900">Tarefas agendadas</h3>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-gray-50 text-xs text-gray-500">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Tarefa</th>
                                    <th scope="col" className="px-5 py-3">Situação</th>
                                    <th scope="col" className="px-5 py-3">Último início</th>
                                    <th scope="col" className="px-5 py-3">Último sucesso</th>
                                    <th scope="col" className="px-5 py-3">Próxima</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {tarefas.map((t) => (
                                    <tr key={t.comando}>
                                        <th scope="row" className="whitespace-nowrap px-5 py-3 font-mono text-xs font-normal text-gray-900">{t.comando}</th>
                                        <td className="px-5 py-3"><Etiqueta situacao={t.situacao} texto={t.texto} /></td>
                                        <td className="whitespace-nowrap px-5 py-3 text-gray-600">{t.ultimo_inicio ?? 'Ainda não'}</td>
                                        <td className="whitespace-nowrap px-5 py-3 text-gray-600">{t.ultimo_sucesso ?? 'Ainda não'}</td>
                                        <td className="whitespace-nowrap px-5 py-3 text-gray-600">{t.situacao === 'desligado' && t.texto.startsWith('Desligada') ? 'Não se aplica' : t.proxima}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {!monitor_externo && (
                    <p className="mt-4 text-sm text-gray-600">
                        O monitor externo está desligado. Com o agendador parado, nenhum e-mail sai: ligue o monitor com SAUDE_TOKEN (docs/DEPLOY.md, item 7).
                    </p>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
