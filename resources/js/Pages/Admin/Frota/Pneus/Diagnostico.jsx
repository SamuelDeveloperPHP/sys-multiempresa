import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AbasPneus from '@/Components/Frota/AbasPneus';
import { novoUuid } from '@/utils/uuid';

export default function PneusDiagnostico({ problemas, conferidos, pode_editar }) {
  const [corrigindo, setCorrigindo] = useState(null);

  return (
    <AuthenticatedLayout>
      <Head title="Diagnóstico de pneus" />
      <div className="w-full p-4 md:p-6">
        <h1 className="mb-3 text-2xl font-bold">Diagnóstico dos dados</h1>
        <AbasPneus atual="Diagnóstico" />

        {problemas.length === 0 && (
          <div className="rounded-lg border bg-white px-4 py-6 text-sm">
            <p className="font-semibold">Nenhum problema nos dados dos pneus.</p>
            <p className="mt-1 text-gray-600">Foi conferido: {conferidos.join(', ')}.</p>
          </div>
        )}
        {problemas.map((p) => (
          <section key={p.tipo} className="mb-6">
            <h2 className="text-lg font-bold">{p.titulo} ({p.total})</h2>
            <p className="mb-2 text-sm text-gray-600">{p.explicacao}</p>
            <div className="overflow-x-auto rounded-lg border bg-white">
              <table className="w-full min-w-[40rem] table-fixed text-sm">
                <thead className="bg-gray-50 text-left"><tr><th scope="col" className="w-1/6 px-3 py-2">Pneu</th><th scope="col" className="w-2/5 px-3 py-2">Detalhe</th><th scope="col" className="px-3 py-2">Correção</th></tr></thead>
                <tbody className="divide-y">
                  {p.pneus.map((a, i) => (
                    <tr key={`${a.pneu_id}-${i}`}>
                      <td className="px-3 py-2">{p.tipo === 'pneu_removido' ? a.numero_fogo : <Link href={route('admin.frota.pneus.show', a.pneu_id)} className="font-medium text-rise-700 hover:underline">{a.numero_fogo}</Link>}</td>
                      <td className="px-3 py-2 text-gray-700">{a.detalhe}</td>
                      <td className="px-3 py-2">{!a.correcao ? <span className="text-gray-600">Precisa ser conferido</span> : <>
                        {a.correcao}
                        {pode_editar && <button type="button" onClick={() => setCorrigindo({ ...a, tipo: p.tipo })} className="ml-3 rounded border border-gray-300 px-2 py-1 text-xs font-medium hover:bg-gray-50">Corrigir</button>}
                      </>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {p.total > p.pneus.length && <p className="mt-1 text-sm text-gray-600">Mostrando os {p.pneus.length} primeiros.</p>}
          </section>
        ))}
        {corrigindo && <ModalCorrecao achado={corrigindo} onClose={() => setCorrigindo(null)} />}
      </div>
    </AuthenticatedLayout>
  );
}

function ModalCorrecao({ achado, onClose }) {
  const { data, setData, post, processing, errors } = useForm({ tipo: achado.tipo, motivo: '', chave: novoUuid() });
  const salvar = (e) => {
    e.preventDefault();
    post(route('admin.frota.pneus.diagnostico.corrigir', achado.pneu_id), { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onKeyDown={(e) => e.key === 'Escape' && onClose()}>
      <form onSubmit={salvar} role="dialog" aria-modal="true" aria-labelledby="titulo-correcao" className="w-full max-w-md space-y-3 rounded-lg bg-white p-5 shadow-xl">
        <h3 id="titulo-correcao" className="text-lg font-bold">Corrigir o pneu {achado.numero_fogo}</h3>
        <p className="text-sm text-gray-700">{achado.correcao}.</p>
        <label className="block text-sm font-medium">Motivo
          <input autoFocus value={data.motivo} onChange={(e) => setData('motivo', e.target.value)} className="mt-1 w-full rounded border border-gray-300 px-3 py-2" />
        </label>
        {(errors.motivo || errors.tipo) && <p role="alert" className="text-sm text-red-700">{errors.motivo ?? errors.tipo}</p>}
        <p className="text-xs text-gray-600">Seu nome, o motivo e o que mudou ficam no Registro.</p>
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded border px-4 py-2 hover:bg-gray-50">Cancelar</button>
          <button type="submit" disabled={processing} className="rounded bg-rise-600 px-4 py-2 text-white hover:bg-rise-700 disabled:opacity-50">{processing ? 'Corrigindo...' : 'Corrigir'}</button>
        </div>
      </form>
    </div>
  );
}
