import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AbasPneus from '@/Components/Frota/AbasPneus';
import { safeLabel } from '@/utils/sanitize';

const campo = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-rise-500';

export default function PneusRegistro({ operacoes, filtros, tipos }) {
  const { errors } = usePage().props;
  const [f, setF] = useState({ pneu: filtros.pneu ?? '', tipo: filtros.tipo ?? '', de: filtros.de ?? '', ate: filtros.ate ?? '' });
  const ir = (dados) => router.get(route('admin.frota.pneus.registro.index'), Object.fromEntries(Object.entries(dados).filter(([, v]) => v)), { preserveState: true });
  const muda = (nome) => (e) => setF({ ...f, [nome]: e.target.value });
  const vazio = { pneu: '', tipo: '', de: '', ate: '' };

  return (
    <AuthenticatedLayout>
      <Head title="Registro de pneus" />
      <div className="w-full p-4 md:p-6">
        <h1 className="mb-3 text-2xl font-bold">Registro de alterações</h1>
        <AbasPneus atual="Registro" />

        <form onSubmit={(e) => { e.preventDefault(); ir(f); }} className="mb-4 grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-5">
          <label className="text-sm font-medium">Nº de fogo<input value={f.pneu} onChange={muda('pneu')} className={campo} /></label>
          <label className="text-sm font-medium">Ação
            <select value={f.tipo} onChange={muda('tipo')} className={campo}><option value="">Todas</option>{Object.entries(tipos).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
          </label>
          <label className="text-sm font-medium">De<input type="date" value={f.de} onChange={muda('de')} className={campo} /></label>
          <label className="text-sm font-medium">Até<input type="date" value={f.ate} onChange={muda('ate')} className={campo} /></label>
          <div className="flex gap-2">
            <button type="submit" className="rounded-lg bg-rise-600 px-4 py-2 text-sm font-medium text-white hover:bg-rise-700">Filtrar</button>
            {Object.values(filtros).some(Boolean) && <button type="button" onClick={() => { setF(vazio); ir(vazio); }} className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium hover:bg-gray-50">Limpar</button>}
          </div>
          {errors.ate && <p role="alert" className="text-sm text-red-700 sm:col-span-2 lg:col-span-5">{errors.ate}</p>}
        </form>

        <div className="overflow-x-auto rounded-lg border bg-white">
          {operacoes.data.length === 0 ? <p className="px-3 py-8 text-center text-sm text-gray-500">Nenhuma alteração encontrada. O registro começou com esta versão do sistema; antes dela, veja o histórico na ficha do pneu.</p> : (
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left"><tr>{['Quando', 'Quem', 'Ação', 'Pneu e o que mudou', 'Dados e motivo'].map((c) => <th key={c} scope="col" className="px-3 py-2">{c}</th>)}</tr></thead>
              <tbody className="divide-y align-top">
                {operacoes.data.map((o) => (
                  <tr key={o.id}>
                    <td className="whitespace-nowrap px-3 py-2 tabular-nums">{o.quando}</td>
                    <td className="px-3 py-2">{o.quem}<span className="block text-xs text-gray-600">{o.origem}</span></td>
                    <td className="px-3 py-2 font-medium">{o.acao}{o.veiculo && <span className="block text-xs font-normal text-gray-600">{o.veiculo}</span>}</td>
                    <td className="px-3 py-2">{o.pneus.map((p) => (
                      <div key={p.numero} className="mb-1 last:mb-0">
                        {p.id ? <Link href={route('admin.frota.pneus.show', p.id)} className="font-medium text-rise-700 hover:underline">{p.numero}</Link> : <span className="font-medium">{p.numero}</span>}
                        {p.mudancas.length === 0 && <span className="text-gray-600"> sem mudança no cadastro</span>}
                        {p.mudancas.map((m) => <span key={m.campo} className="block text-xs text-gray-700">{m.campo}: {m.antes ?? 'vazio'} → {m.depois ?? 'vazio'}</span>)}
                      </div>
                    ))}</td>
                    <td className="max-w-xs px-3 py-2 text-xs text-gray-700 [overflow-wrap:anywhere]">
                      {o.dados.map((d) => `${d.nome}: ${d.valor}`).join(' · ')}
                      {o.motivo && <span className="block whitespace-pre-line text-gray-900">{o.motivo}</span>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
        {operacoes.last_page > 1 && (
          <nav aria-label="Páginas" className="mt-3 flex flex-wrap gap-1">
            {operacoes.links.map((l, i) => <Link key={i} href={l.url ?? '#'} className={`rounded border px-3 py-1 text-sm ${l.active ? 'bg-rise-600 text-white' : 'bg-white'} ${l.url ? '' : 'pointer-events-none opacity-40'}`} dangerouslySetInnerHTML={safeLabel(l.label)} />)}
          </nav>
        )}
      </div>
    </AuthenticatedLayout>
  );
}
