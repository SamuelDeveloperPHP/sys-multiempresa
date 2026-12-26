import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';

const VAZIA = { medida: '', estoque_minimo: '', vidas_max: '', pressao_min: '', pressao_max: '', pressao_dianteiro_min: '', pressao_dianteiro_max: '' };
const nulo = (v) => (v === '' ? null : v);
const faixa = (min, max) => (min == null && max == null ? '—' : `${min ?? '…'} a ${max ?? '…'} psi`);

// Em escopo de módulo: dentro da página, cada tecla recriaria o campo e tiraria o foco.
function Campo({ form, nome, label, ajuda, erro, ...resto }) {
  const id = `campo-${nome}`;
  const mensagem = erro ?? form.errors[nome];
  return (
    <div>
      <label htmlFor={id} className="mb-1 block text-xs font-semibold uppercase text-gray-700">{label}</label>
      <input id={id} type="number" value={form.data[nome]} onChange={(e) => form.setData(nome, e.target.value)}
        aria-invalid={!!mensagem} aria-describedby={`${id}-ajuda`} className="w-full rounded border border-gray-300 px-3 py-2 disabled:bg-gray-50" {...resto} />
      <p id={`${id}-ajuda`} className={`mt-1 text-xs ${mensagem ? 'text-red-700' : 'text-gray-500'}`}>{mensagem ?? ajuda}</p>
    </div>
  );
}

export default function PneuRegras({ politica, personalizada, medidas, medidas_sem_regra, destinatarios_padrao, pode_editar }) {
  const geral = useForm({ ...politica, vidas_max: politica.vidas_max ?? '', emails: (politica.emails ?? []).join('\n') });
  const [editando, setEditando] = useState(null); // regra em edição, ou {} para uma nova
  const salvar = (e) => {
    e.preventDefault();
    geral.transform((d) => ({ ...d, vidas_max: nulo(d.vidas_max), emails: d.emails.split(/[\s,;]+/).filter(Boolean) }));
    geral.put(route('admin.frota.pneus.regras.update'), { preserveScroll: true });
  };
  const excluir = (r) => confirm(`Remover a regra da medida ${r.medida}? O estoque mínimo e a faixa de pressão dela deixam de ser verificados.`)
    && router.delete(route('admin.frota.pneus.regras.medida.excluir', r.id), { preserveScroll: true });
  const erroEmail = Object.entries(geral.errors).find(([k]) => k.startsWith('emails'))?.[1];

  return (
    <AuthenticatedLayout>
      <Head title="Regras de pneus" />
      <div className="w-full max-w-5xl p-4 md:p-6">
        <header className="mb-5">
          <h1 className="text-2xl font-bold">Regras de pneus</h1>
          <p className="text-sm text-gray-600">Valem para a empresa selecionada e definem quando um alerta abre.{!personalizada && ' Hoje valem os padrões do sistema.'}</p>
          <Link href={route('admin.frota.pneus.alertas.index')} className="text-sm text-gray-600 hover:underline">← voltar aos alertas</Link>
        </header>

        <form onSubmit={salvar} className="mb-8 rounded-lg border bg-white p-4 md:p-6">
          <fieldset disabled={!pode_editar} className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <legend className="mb-3 text-lg font-bold">Regras gerais</legend>
            <Campo form={geral} nome="sulco_minimo" label="Sulco mínimo (mm)" step="0.1" required ajuda="Abaixo disso o alerta é crítico. O limite legal é 1,6 mm." />
            <Campo form={geral} nome="sulco_alerta" label="Alerta de sulco (mm)" step="0.1" required ajuda="Avisa com antecedência para programar a troca." />
            <Campo form={geral} nome="inspecao_dias" label="Prazo entre inspeções (dias)" min="1" required ajuda="Conta para os pneus montados." />
            <Campo form={geral} nome="dot_anos" label="Idade máxima (anos)" min="1" required ajuda="Contada da fabricação, pelo código DOT." />
            <Campo form={geral} nome="dot_aviso_meses" label="Avisar antes da idade máxima (meses)" min="0" required ajuda="Tempo para comprar o substituto." />
            <Campo form={geral} nome="vidas_max" label="Máximo de recapagens" min="0" ajuda="Vazio: sem limite. A medida pode ter o próprio limite." />
            <div className="sm:col-span-2 lg:col-span-3">
              <label htmlFor="emails" className="mb-1 block text-xs font-semibold uppercase text-gray-700">E-mails que recebem os avisos</label>
              <textarea id="emails" rows={3} value={geral.data.emails} onChange={(e) => geral.setData('emails', e.target.value)} aria-invalid={!!erroEmail} aria-describedby="emails-ajuda" className="w-full rounded border border-gray-300 px-3 py-2" />
              <p id="emails-ajuda" className={`mt-1 text-xs [overflow-wrap:anywhere] ${erroEmail ? 'text-red-700' : 'text-gray-500'}`}>
                {erroEmail ?? `Um por linha.${destinatarios_padrao?.length ? ` Vazio: vai para ${destinatarios_padrao.join(', ')}.` : ''}`}
              </p>
            </div>
            {pode_editar && <div className="sm:col-span-2 lg:col-span-3"><button type="submit" disabled={geral.processing} className="rounded bg-rise-600 px-4 py-2 text-white hover:bg-rise-700 disabled:opacity-50">{geral.processing ? 'Salvando...' : 'Salvar regras gerais'}</button></div>}
          </fieldset>
        </form>

        <section>
          <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-bold">Regras por medida</h2>
            {pode_editar && <button type="button" onClick={() => setEditando({})} className="rounded-lg border bg-white px-3 py-1.5 text-sm font-medium hover:bg-gray-50">Adicionar medida</button>}
          </div>
          {medidas_sem_regra.length > 0 && (
            <div className="mb-3 text-sm text-gray-600">Em uso sem regra:{' '}
              {medidas_sem_regra.map((m, i) => (
                <span key={m.medida}>{i > 0 && ', '}{pode_editar
                  ? <button type="button" onClick={() => setEditando({ medida: m.medida })} className="font-medium text-rise-700 underline-offset-2 hover:underline">{m.medida}</button>
                  : m.medida} ({m.total})</span>
              ))}
            </div>
          )}
          <div className="overflow-x-auto rounded-lg border bg-white">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left">
                <tr>
                  <th scope="col" className="px-3 py-2">Medida</th><th scope="col" className="px-3 py-2">Estoque / mínimo</th><th scope="col" className="px-3 py-2">Pressão</th>
                  <th scope="col" className="px-3 py-2">Pressão no eixo dianteiro</th><th scope="col" className="px-3 py-2">Recapagens</th><th scope="col" className="px-3 py-2"><span className="sr-only">Ações</span></th>
                </tr>
              </thead>
              <tbody className="divide-y">
                {medidas.length === 0 ? <tr><td colSpan={6} className="px-3 py-8 text-center text-gray-500">Nenhuma regra por medida. Sem elas, pressão e estoque mínimo não são verificados.</td></tr> : medidas.map((r) => (
                  <tr key={r.id}>
                    <td className="whitespace-nowrap px-3 py-2.5 font-medium">{r.medida}</td>
                    <td className="px-3 py-2.5 tabular-nums">{r.em_uso?.estoque ?? 0} / {r.estoque_minimo ?? '—'}</td>
                    <td className="whitespace-nowrap px-3 py-2.5">{faixa(r.pressao_min, r.pressao_max)}</td>
                    <td className="whitespace-nowrap px-3 py-2.5">{r.pressao_dianteiro_min == null && r.pressao_dianteiro_max == null ? 'A mesma' : faixa(r.pressao_dianteiro_min ?? r.pressao_min, r.pressao_dianteiro_max ?? r.pressao_max)}</td>
                    <td className="px-3 py-2.5">{r.vidas_max ?? 'Regra geral'}</td>
                    <td className="space-x-2 whitespace-nowrap px-3 py-2.5 text-right">{pode_editar && <>
                      <button type="button" onClick={() => setEditando(r)} className="rounded border px-2.5 py-1 text-xs font-medium hover:bg-gray-50">Editar</button>
                      <button type="button" onClick={() => excluir(r)} className="rounded border border-red-200 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Remover</button>
                    </>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
        {editando && <ModalMedida regra={editando} onClose={() => setEditando(null)} />}
      </div>
    </AuthenticatedLayout>
  );
}

function ModalMedida({ regra, onClose }) {
  const form = useForm(Object.fromEntries(Object.keys(VAZIA).map((k) => [k, regra[k] ?? ''])));
  const salvar = (e) => {
    e.preventDefault();
    form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, nulo(v)])));
    form.post(route('admin.frota.pneus.regras.medida'), { preserveScroll: true, onSuccess: onClose });
  };
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-black/40 p-4" onKeyDown={(e) => e.key === 'Escape' && onClose()}>
      <form onSubmit={salvar} role="dialog" aria-modal="true" aria-labelledby="titulo-medida" className="max-h-full w-full max-w-lg overflow-y-auto rounded-lg bg-white p-5 shadow-xl">
        <h3 id="titulo-medida" className="mb-4 text-lg font-bold">{regra.id ? `Regra da medida ${regra.medida}` : 'Nova regra por medida'}</h3>
        <div className="grid grid-cols-2 gap-3">
          <div className="col-span-2"><Campo form={form} nome="medida" label="Medida" type="text" required autoFocus={!regra.medida} readOnly={!!regra.id} maxLength={40} ajuda="Como no cadastro do pneu, por exemplo 275/80 R22.5." /></div>
          <Campo form={form} nome="pressao_min" label="Pressão mínima (psi)" min="1" />
          <Campo form={form} nome="pressao_max" label="Pressão máxima (psi)" min="1" />
          <Campo form={form} nome="pressao_dianteiro_min" label="Mínima no dianteiro" min="1" ajuda="Vazio: a mesma dos outros eixos." />
          <Campo form={form} nome="pressao_dianteiro_max" label="Máxima no dianteiro" min="1" ajuda="Vazio: a mesma dos outros eixos." />
          <Campo form={form} nome="estoque_minimo" label="Estoque mínimo" min="0" ajuda="Só conta pneu pronto para montar." />
          <Campo form={form} nome="vidas_max" label="Máximo de recapagens" min="0" ajuda="Vazio: usa a regra geral." />
        </div>
        <div className="mt-4 flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded border px-4 py-2 hover:bg-gray-50">Cancelar</button>
          <button type="submit" disabled={form.processing} className="rounded bg-rise-600 px-4 py-2 text-white hover:bg-rise-700 disabled:opacity-50">{form.processing ? 'Salvando...' : 'Salvar'}</button>
        </div>
      </form>
    </div>
  );
}
