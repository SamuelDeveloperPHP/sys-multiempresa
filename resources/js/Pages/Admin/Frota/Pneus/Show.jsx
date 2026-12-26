import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Severidade from '@/Components/Frota/Severidade';
import { novoUuid } from '@/utils/uuid';

const hoje = () => new Date().toLocaleDateString('en-CA'); // YYYY-MM-DD local
const COM_MEDICAO = ['montagem', 'desmontagem', 'rodizio'];
// São datas sem hora: passar por Date mostraria o dia anterior no fuso do Brasil.
const fmtData = (d) => (d ? String(d).slice(0, 10).split('-').reverse().join('/') : '—');
const fmtMoney = (v) => (v == null ? '—' : Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }));
const vidaLabel = (v) => (v > 0 ? `${v}ª vida` : 'Novo');
const TIPO_MOV = { compra: 'Compra', montagem: 'Montagem', desmontagem: 'Desmontagem', rodizio: 'Rodízio', recapagem: 'Recapagem', conserto: 'Conserto', sucateamento: 'Sucateamento' };
const SIT = { estoque: 'Estoque', montado: 'Montado', recapadora: 'Recapadora', conserto: 'Conserto', sucata: 'Sucata' };

export default function PneuShow({ pneu, cpk, movimentacoes, inspecoes, alertas = [], vidas = {}, fabricacao = null, pode_editar = false }) {
  const { flash } = usePage().props;
  const [modal, setModal] = useState(null); // 'recapar' | 'consertar' | 'sucatear' | 'inspecionar'
  const [corrigindo, setCorrigindo] = useState(null);
  const comProblema = new Set((cpk.problemas ?? []).map((p) => p.movimentacao_id));
  const sucata = pneu.situacao === 'sucata';
  const montado = pneu.situacao === 'montado';

  return (
    <AuthenticatedLayout>
      <Head title={`Pneu ${pneu.numero_fogo}`} />
      <div className="p-4 md:p-6 w-full">
        <header className="mb-4 flex flex-wrap items-start justify-between gap-3">
          <div>
            <h1 className="text-2xl font-bold flex items-center gap-3">
              Pneu {pneu.numero_fogo}
              <span className="px-2 py-0.5 rounded text-sm bg-gray-100 text-gray-700">{SIT[pneu.situacao] ?? pneu.situacao}</span>
              <span className="px-2 py-0.5 rounded text-sm bg-indigo-50 text-indigo-700">{vidaLabel(pneu.vida_atual)}{vidas.limite != null ? ` (limite: ${vidas.limite} recapagens)` : ''}</span>
            </h1>
            <p className="text-gray-600">{[pneu.marca, pneu.modelo, pneu.medida, pneu.desenho, fabricacao && `fabricado em ${fabricacao}`].filter(Boolean).join(' · ') || '—'}</p>
            <Link href={route('admin.frota.pneus.index')} className="text-sm text-gray-600 hover:underline">← voltar ao catálogo</Link>
          </div>
          <div className="flex flex-wrap gap-2">
            <button onClick={() => setModal('inspecionar')} className="px-3 py-1.5 bg-teal-600 text-white rounded text-sm hover:bg-teal-700">Inspecionar</button>
            <button onClick={() => setModal('recapar')} disabled={pneu.situacao !== 'recapadora' || vidas.pode_recapar === false} title={vidas.pode_recapar === false ? 'O pneu chegou ao limite de recapagens' : pneu.situacao !== 'recapadora' ? 'Envie o pneu para a recapadora antes de registrar a recapagem' : undefined} className="px-3 py-1.5 bg-amber-600 text-white rounded text-sm hover:bg-amber-700 disabled:opacity-40">Recapar</button>
            <button onClick={() => setModal('consertar')} disabled={pneu.situacao !== 'conserto'} title={pneu.situacao !== 'conserto' ? 'Envie o pneu para conserto antes de registrar o serviço' : undefined} className="px-3 py-1.5 bg-orange-600 text-white rounded text-sm hover:bg-orange-700 disabled:opacity-40">Consertar</button>
            <button onClick={() => setModal('sucatear')} disabled={sucata || montado} title={montado ? 'Desmonte o pneu do veículo antes de sucatear' : undefined} className="px-3 py-1.5 bg-gray-700 text-white rounded text-sm hover:bg-gray-800 disabled:opacity-40">Sucatear</button>
          </div>
        </header>

        {alertas.length > 0 && (
          <section aria-label="Alertas do pneu" className="mb-6 rounded-lg border bg-white divide-y">
            {alertas.map((a) => (
              <p key={a.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 text-sm">
                <Severidade valor={a.severidade} />
                <span className="text-gray-800">{a.mensagem}</span>
                {a.reconhecido_em && <span className="text-xs text-gray-500">Reconhecido</span>}
              </p>
            ))}
          </section>
        )}

        {/* CPK */}
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
          <div className="bg-white rounded-lg border p-4">
            <p className="text-xs uppercase text-gray-500">CPK</p>
            <p className="text-2xl font-bold mt-1">{cpk.cpk == null ? '—' : `R$ ${Number(cpk.cpk).toLocaleString('pt-BR', { minimumFractionDigits: 3, maximumFractionDigits: 4 })}`}</p>
            <p className="text-xs text-gray-500">{cpk.cpk_label}</p>
          </div>
          <Info label="Rodado" value={cpk.rodado ? `${Number(cpk.rodado).toLocaleString('pt-BR')} ${cpk.unidade}` : '—'} />
          <Info label="Custo total" value={fmtMoney(cpk.custo_total)} />
          <Info label="Compra / Recap / Conserto" value={`${fmtMoney(cpk.custo_compra)} · ${fmtMoney(cpk.custo_recapagens)} · ${fmtMoney(cpk.custo_consertos)}`} small />
        </div>

        {cpk.problemas?.length > 0 && (
          <section aria-label="Problemas nas medições" className="mb-6 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <p className="font-semibold">{cpk.parcial ? 'O rodado e o CPK não contam toda a vida deste pneu' : 'Confira as medições deste pneu'}</p>
            <ul className="mt-1 list-disc space-y-0.5 pl-5">
              {cpk.problemas.map((p, i) => <li key={i}>{p.mensagem}</li>)}
            </ul>
            {pode_editar && cpk.problemas.some((p) => p.movimentacao_id) && <p className="mt-2">Se a medição foi digitada errado, use Corrigir no histórico abaixo.</p>}
          </section>
        )}

        {/* Ledger */}
        <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
          <h2 className="text-lg font-bold">Histórico (ledger)</h2>
          <Link href={route('admin.frota.pneus.registro.index', { pneu: pneu.numero_fogo })} className="text-sm font-medium text-rise-700 hover:underline">Ver quem alterou este pneu</Link>
        </div>
        <div className="bg-white rounded-lg border overflow-x-auto mb-6">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 text-left">
              <tr>
                <th className="px-3 py-2">Data</th><th className="px-3 py-2">Evento</th>
                <th className="px-3 py-2">Veículo</th><th className="px-3 py-2">Posição</th>
                <th className="px-3 py-2 text-right">Medição</th><th className="px-3 py-2 text-right">Valor</th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {movimentacoes.length === 0 ? (
                <tr><td colSpan={6} className="text-center text-gray-500 py-6">Sem movimentações.</td></tr>
              ) : movimentacoes.map((m) => (
                <tr key={m.id} className="hover:bg-gray-50">
                  <td className="px-3 py-2">{fmtData(m.data)}</td>
                  <td className="px-3 py-2 font-medium">{TIPO_MOV[m.tipo] ?? m.tipo}{m.tipo === 'recapagem' && m.vida_resultante ? ` (${m.vida_resultante}ª vida)` : ''}{m.observacao && <span className="block max-w-md whitespace-pre-line text-xs font-normal text-gray-600 [overflow-wrap:anywhere]">{m.observacao}</span>}</td>
                  <td className="px-3 py-2 text-gray-600">{m.veiculo?.prefixo ?? '—'}</td>
                  <td className="px-3 py-2">{m.posicao_anterior ? `${m.posicao_anterior} → ${m.posicao}` : (m.posicao ?? '—')}</td>
                  <td className="px-3 py-2 text-right">{m.medicao != null ? `${Number(m.medicao).toLocaleString('pt-BR')} ${m.medicao_tipo ?? ''}` : '—'}
                    {pode_editar && COM_MEDICAO.includes(m.tipo) && <button type="button" onClick={() => setCorrigindo(m)} className={`ml-2 text-xs font-medium underline-offset-2 hover:underline ${comProblema.has(m.id) ? 'text-red-700' : 'text-gray-500'}`} aria-label={`Corrigir a medição de ${fmtData(m.data)}`}>Corrigir</button>}
                  </td>
                  <td className="px-3 py-2 text-right">{m.valor != null ? fmtMoney(m.valor) : '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {/* Inspeções */}
        <h2 className="text-lg font-bold mb-2">Inspeções</h2>
        <div className="bg-white rounded-lg border overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 text-left">
              <tr>
                <th className="px-3 py-2">Data</th><th className="px-3 py-2 text-right">Sulco (mm)</th>
                <th className="px-3 py-2 text-right">Pressão (psi)</th><th className="px-3 py-2">Veículo</th>
                <th className="px-3 py-2">Observação</th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {inspecoes.length === 0 ? (
                <tr><td colSpan={5} className="text-center text-gray-500 py-6">Sem inspeções.</td></tr>
              ) : inspecoes.map((i) => (
                <tr key={i.id} className="hover:bg-gray-50">
                  <td className="px-3 py-2">{fmtData(i.data)}</td>
                  <td className="px-3 py-2 text-right font-medium">{i.sulco_mm ?? '—'}</td>
                  <td className="px-3 py-2 text-right">{i.pressao_psi ?? '—'}</td>
                  <td className="px-3 py-2 text-gray-600">{i.veiculo?.prefixo ?? '—'}</td>
                  <td className="px-3 py-2 text-gray-600">{i.observacao ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {modal && <ModalAcao pneu={pneu} tipo={modal} onClose={() => setModal(null)} />}
        {corrigindo && <ModalMedicao pneu={pneu} evento={corrigindo} onClose={() => setCorrigindo(null)} />}
      </div>
    </AuthenticatedLayout>
  );
}

function Info({ label, value, small }) {
  return (
    <div className="bg-white rounded-lg border p-4">
      <p className="text-xs uppercase text-gray-500">{label}</p>
      <p className={`font-semibold mt-1 ${small ? 'text-xs' : ''}`}>{value}</p>
    </div>
  );
}

const TITULO = { recapar: 'Registrar recapagem', consertar: 'Registrar conserto', sucatear: 'Sucatear pneu', inspecionar: 'Nova inspeção' };

// Campo em escopo de módulo (evita remontar o input a cada tecla / perda de foco).
function CampoModal({ label, name, type = 'text', step, data, setData, errors }) {
  return (
    <div>
      <label className="block text-xs font-semibold text-gray-700 mb-1 uppercase">{label}</label>
      <input type={type} step={step} value={data[name]} onChange={(e) => setData(name, e.target.value)} className="w-full border border-gray-300 rounded px-3 py-2" />
      {errors[name] && <p className="text-red-600 text-xs mt-1">{errors[name]}</p>}
    </div>
  );
}

function ModalMedicao({ pneu, evento, onClose }) {
  const { data, setData, patch, processing, errors } = useForm({ medicao: evento.medicao ?? '', medicao_tipo: evento.medicao_tipo ?? 'km', motivo: '', chave: novoUuid() });
  const salvar = (e) => {
    e.preventDefault();
    patch(route('admin.frota.pneus.medicao', [pneu.id, evento.id]), { preserveScroll: true, onSuccess: onClose });
  };
  const p = { data, setData, errors };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onKeyDown={(e) => e.key === 'Escape' && onClose()}>
      <form onSubmit={salvar} role="dialog" aria-modal="true" aria-labelledby="titulo-medicao" className="grid w-full max-w-md grid-cols-2 gap-3 rounded-lg bg-white p-5 shadow-xl">
        <h3 id="titulo-medicao" className="col-span-2 text-lg font-bold">Corrigir medição</h3>
        <p className="col-span-2 text-sm text-gray-600">{TIPO_MOV[evento.tipo] ?? evento.tipo} em {fmtData(evento.data)}. O valor atual e o motivo ficam guardados no histórico.</p>
        <CampoModal label="Medição" name="medicao" type="number" {...p} />
        <label className="block text-xs font-semibold uppercase text-gray-700">Unidade
          <select value={data.medicao_tipo} onChange={(e) => setData('medicao_tipo', e.target.value)} className="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-base font-normal normal-case"><option value="km">km</option><option value="hr">horas</option></select>
        </label>
        <div className="col-span-2"><CampoModal label="Motivo" name="motivo" {...p} /></div>
        <div className="col-span-2 flex justify-end gap-2">
          <button type="button" onClick={onClose} className="rounded border px-4 py-2 hover:bg-gray-50">Cancelar</button>
          <button type="submit" disabled={processing} className="rounded bg-rise-600 px-4 py-2 text-white hover:bg-rise-700 disabled:opacity-50">{processing ? 'Salvando...' : 'Corrigir medição'}</button>
        </div>
      </form>
    </div>
  );
}

function ModalAcao({ pneu, tipo, onClose }) {
  const { data, setData, post, processing, errors } = useForm({
    data: hoje(), valor: '', observacao: '', sulco_mm: '', pressao_psi: '', medicao: '',
    chave: novoUuid(), // o reenvio deste formulário não registra a operação de novo
  });
  const submit = (e) => {
    e.preventDefault();
    post(route(`admin.frota.pneus.${tipo}`, pneu.id), { preserveScroll: true, onSuccess: onClose });
  };
  const p = { data, setData, errors };

  return (
    <div className="fixed inset-0 bg-black/40 flex items-center justify-center z-50 p-4" onClick={onClose}>
      <div className="bg-white rounded-lg shadow-xl w-full max-w-md p-5" onClick={(e) => e.stopPropagation()}>
        <div className="flex items-center justify-between mb-4">
          <h3 className="text-lg font-bold">{TITULO[tipo]}</h3>
          <button onClick={onClose} className="text-gray-400 hover:text-gray-600">✕</button>
        </div>
        <form onSubmit={submit} className="grid grid-cols-2 gap-3">
          <CampoModal label="Data *" name="data" type="date" {...p} />
          {(tipo === 'recapar' || tipo === 'consertar') && <CampoModal label="Valor (R$)" name="valor" type="number" step="0.01" {...p} />}
          {tipo === 'inspecionar' && <>
            <CampoModal label="Sulco (mm)" name="sulco_mm" type="number" step="0.1" {...p} />
            <CampoModal label="Pressão (psi)" name="pressao_psi" type="number" step="1" {...p} />
            <CampoModal label="Medição (km/hr)" name="medicao" type="number" {...p} />
          </>}
          <div className="col-span-2">
            <label className="block text-xs font-semibold text-gray-700 mb-1 uppercase">Observação</label>
            <textarea value={data.observacao} onChange={(e) => setData('observacao', e.target.value)} rows={2} className="w-full border border-gray-300 rounded px-3 py-2" />
          </div>
          <div className="col-span-2 flex justify-end gap-2 mt-1">
            <button type="button" onClick={onClose} className="px-4 py-2 border rounded hover:bg-gray-50">Cancelar</button>
            <button type="submit" disabled={processing} className="px-4 py-2 bg-rise-600 text-white rounded hover:bg-rise-700 disabled:opacity-50">{processing ? 'Salvando...' : 'Confirmar'}</button>
          </div>
        </form>
      </div>
    </div>
  );
}
