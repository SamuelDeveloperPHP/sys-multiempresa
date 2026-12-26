import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AbasPneus from '@/Components/Frota/AbasPneus';
import Severidade, { SEVERIDADES } from '@/Components/Frota/Severidade';
import { safeLabel } from '@/utils/sanitize';

const SITUACOES = { pendentes: 'Pendentes', reconhecidos: 'Reconhecidos', resolvidos: 'Resolvidos' };
const ENVIO = {
  enviado: ['Enviado', 'text-green-800'], falhou: ['Falhou', 'text-red-700'], enviando: ['Sem confirmação', 'text-amber-800'],
  substituido: ['Substituído por um envio mais novo', 'text-gray-600'], cancelado: ['Cancelado', 'text-gray-600'],
};
const MOTIVO = { novos: 'Alertas novos', resumo: 'Resumo semanal', teste: 'Teste' };
const quando = (d) => (d ? new Date(d).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—');
const botao = 'rounded-lg border bg-white px-3 py-1.5 text-sm font-medium hover:bg-gray-50 disabled:opacity-50';

export default function PneuAlertas({ alertas, filtros, tipos, totais, veiculo, envios, destinatarios, pode_editar }) {
  const [marcados, setMarcados] = useState([]);
  const [observacao, setObservacao] = useState('');
  const [enviando, setEnviando] = useState(false);
  const situacao = filtros.situacao;
  const selecionavel = pode_editar && situacao !== 'resolvidos';

  // A lista muda depois de cada ação ou filtro: marcação antiga não pode valer para outra linha.
  useEffect(() => { setMarcados([]); }, [alertas]);

  const filtrar = (extra) => {
    const dados = { ...filtros, ...extra };
    router.get(route('admin.frota.pneus.alertas.index'), Object.fromEntries(Object.entries(dados).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
  };
  const postar = (rota, dados = {}, aoDarCerto) => router.post(rota, dados, {
    preserveScroll: true, onStart: () => setEnviando(true), onFinish: () => setEnviando(false), onSuccess: aoDarCerto,
  });
  const reconhecer = () => postar(route('admin.frota.pneus.alertas.reconhecer'),
    { ids: marcados, observacao, desfazer: situacao === 'reconhecidos' }, () => setObservacao(''));
  const todos = alertas.data.length > 0 && marcados.length === alertas.data.length;
  const total = Object.values(totais.severidade).reduce((s, n) => s + Number(n), 0);

  return (
    <AuthenticatedLayout>
      <Head title="Alertas de pneus" />
      <div className="p-4 md:p-6 w-full">
        <header className="mb-4 flex flex-wrap items-start justify-between gap-3">
          <h1 className="text-2xl font-bold">Alertas de pneus</h1>
          <div className="flex flex-wrap gap-2">
            {pode_editar && <button type="button" disabled={enviando} onClick={() => postar(route('admin.frota.pneus.alertas.avaliar'))} className={botao}>Avaliar agora</button>}
          </div>
        </header>
        <AbasPneus atual="Alertas" />

        <div className="mb-4 flex flex-wrap items-center gap-2" role="group" aria-label="Situação">
          {Object.entries(SITUACOES).map(([k, v]) => (
            <button key={k} type="button" aria-pressed={situacao === k} onClick={() => filtrar({ situacao: k, tipo: '', severidade: '' })}
              className={`rounded-lg border px-3 py-1.5 text-sm font-medium ${situacao === k ? 'border-rise-600 bg-rise-600 text-white' : 'bg-white hover:bg-gray-50'}`}>{v}</button>
          ))}
        </div>

        <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
          <Total label="Todos" valor={total} ativo={!filtros.severidade} onClick={() => filtrar({ severidade: '' })} />
          {Object.entries(SEVERIDADES).map(([k, s]) => (
            <Total key={k} label={s.label} valor={totais.severidade[k] ?? 0} ativo={filtros.severidade === k} onClick={() => filtrar({ severidade: k })} />
          ))}
        </div>

        {filtros.veiculo && <button type="button" onClick={() => filtrar({ veiculo: '' })} className={`${botao} mb-4`}>Veículo {veiculo ?? filtros.veiculo} <span aria-hidden="true">✕</span><span className="sr-only">remover filtro</span></button>}

        <label className="mb-4 block max-w-sm text-xs font-semibold uppercase text-gray-600">Tipo de alerta
          <select value={filtros.tipo ?? ''} onChange={(e) => filtrar({ tipo: e.target.value })} className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal normal-case">
            <option value="">Todos os tipos</option>
            {Object.entries(tipos).map(([k, v]) => <option key={k} value={k}>{v} ({totais.tipo[k] ?? 0})</option>)}
          </select>
        </label>

        <div className="overflow-x-auto rounded-lg border bg-white">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 text-left">
              <tr>
                {selecionavel && <th scope="col" className="w-10 px-3 py-2"><input type="checkbox" aria-label="Selecionar todos desta página" checked={todos} onChange={() => setMarcados(todos ? [] : alertas.data.map((a) => a.id))} /></th>}
                <th scope="col" className="px-3 py-2">Severidade</th>
                <th scope="col" className="px-3 py-2">Pneu ou medida</th>
                <th scope="col" className="px-3 py-2">Alerta</th>
                <th scope="col" className="px-3 py-2">Veículo</th>
                <th scope="col" className="px-3 py-2">{situacao === 'resolvidos' ? 'Resolvido em' : 'Aberto em'}</th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {alertas.data.length === 0 ? (
                <tr><td colSpan={6} className="px-3 py-10 text-center text-gray-500">{filtros.tipo || filtros.severidade || filtros.veiculo ? 'Nenhum alerta com estes filtros.' : { pendentes: 'Nenhum alerta pendente.', reconhecidos: 'Nenhum alerta reconhecido.', resolvidos: 'Nenhum alerta resolvido ainda.' }[situacao]}</td></tr>
              ) : alertas.data.map((a) => (
                <tr key={a.id} className="align-top">
                  {selecionavel && <td className="px-3 py-2.5"><input type="checkbox" aria-label={`Selecionar ${a.tipo} ${a.numero_fogo ?? a.medida ?? ''}`} checked={marcados.includes(a.id)}
                    onChange={() => setMarcados(marcados.includes(a.id) ? marcados.filter((i) => i !== a.id) : [...marcados, a.id])} /></td>}
                  <td className="px-3 py-2.5"><Severidade valor={a.severidade} /></td>
                  <td className="whitespace-nowrap px-3 py-2.5 font-medium">
                    {a.pneu_id ? <Link href={route('admin.frota.pneus.show', a.pneu_id)} className="text-rise-700 hover:underline">{a.numero_fogo}</Link> : a.medida}
                  </td>
                  <td className="min-w-[16rem] px-3 py-2.5">
                    <p className="font-medium text-gray-800">{a.tipo}</p>
                    <p className="text-gray-600">{a.mensagem}</p>
                    {a.agravado_em && !a.resolvido_em && <p className="text-xs text-red-700">Piorou em {quando(a.agravado_em)}</p>}
                    {a.reconhecido_em && <p className="text-xs text-gray-500">Reconhecido por {a.reconhecido_por ?? 'usuário removido'} em {quando(a.reconhecido_em)}{a.reconhecido_obs ? `: ${a.reconhecido_obs}` : ''}</p>}
                  </td>
                  <td className="whitespace-nowrap px-3 py-2.5 text-gray-600">{a.veiculo ? `${a.veiculo} (${a.posicao})` : '—'}</td>
                  <td className="whitespace-nowrap px-3 py-2.5 text-gray-600">{quando(situacao === 'resolvidos' ? a.resolvido_em : a.aberto_em)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>

        {/* Fica abaixo da lista: acima, empurraria as linhas entre um clique e outro. */}
        {selecionavel && marcados.length > 0 && (
          <div className="sticky bottom-2 z-10 mt-3 flex flex-wrap items-end gap-3 rounded-lg border border-rise-600 bg-white p-3 shadow-lg">
            <p className="py-2 text-sm font-semibold">{marcados.length} {marcados.length === 1 ? 'selecionado' : 'selecionados'}</p>
            {situacao === 'pendentes' && (
              <label className="min-w-[14rem] flex-1 text-xs font-semibold uppercase text-gray-600">O que será feito (opcional)
                <input maxLength={255} value={observacao} onChange={(e) => setObservacao(e.target.value)} className="mt-1 w-full rounded border border-gray-300 px-3 py-2 text-sm font-normal normal-case" />
              </label>
            )}
            <button type="button" disabled={enviando} onClick={reconhecer} className="rounded-lg bg-rise-600 px-4 py-2 text-sm font-medium text-white hover:bg-rise-700 disabled:opacity-50">
              {situacao === 'reconhecidos' ? 'Voltar para pendentes' : 'Reconhecer'}
            </button>
          </div>
        )}

        {alertas.links?.length > 3 && (
          <nav aria-label="Páginas" className="mt-4 flex flex-wrap justify-center gap-1">
            {alertas.links.map((l, i) => (
              <Link key={i} href={l.url ?? '#'} preserveScroll aria-current={l.active ? 'page' : undefined}
                className={`rounded px-3 py-1 text-sm ${l.active ? 'bg-rise-600 text-white' : l.url ? 'border bg-white hover:bg-gray-50' : 'pointer-events-none opacity-30'}`}
                dangerouslySetInnerHTML={safeLabel(l.label)} />
            ))}
          </nav>
        )}

        <section className="mt-8">
          <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-bold">E-mails enviados</h2>
            {pode_editar && <button type="button" disabled={enviando || destinatarios.length === 0} onClick={() => postar(route('admin.frota.pneus.alertas.testar'))} className={botao}>Enviar e-mail de teste</button>}
          </div>
          <p className="mb-3 text-sm text-gray-600 [overflow-wrap:anywhere]">
            {destinatarios.length ? `Os avisos vão para ${destinatarios.join(', ')}.` : 'Nenhum destinatário. Informe os e-mails em Regras para os avisos saírem.'}
          </p>
          <div className="overflow-x-auto rounded-lg border bg-white">
            <table className="w-full text-sm">
              <thead className="bg-gray-50 text-left">
                <tr><th scope="col" className="px-3 py-2">Quando</th><th scope="col" className="px-3 py-2">Envio</th><th scope="col" className="px-3 py-2">Resultado</th><th scope="col" className="px-3 py-2">Tentativas</th><th scope="col" className="px-3 py-2"><span className="sr-only">Ações</span></th></tr>
              </thead>
              <tbody className="divide-y">
                {envios.length === 0 ? <tr><td colSpan={5} className="px-3 py-6 text-center text-gray-500">Nenhum e-mail enviado ainda.</td></tr> : envios.map((e) => (
                  <tr key={e.id} className="align-top">
                    <td className="whitespace-nowrap px-3 py-2.5">{quando(e.em)}</td>
                    <td className="px-3 py-2.5">{MOTIVO[e.motivo]}{e.motivo !== 'teste' && ` (${e.total})`}</td>
                    <td className="min-w-[14rem] px-3 py-2.5"><span className={`font-semibold ${ENVIO[e.situacao]?.[1]}`}>{ENVIO[e.situacao]?.[0] ?? e.situacao}</span>{e.erro && <p className="text-gray-600">{e.erro}</p>}</td>
                    <td className="px-3 py-2.5 tabular-nums">{e.tentativas}</td>
                    <td className="px-3 py-2.5 text-right">{pode_editar && e.situacao === 'falhou' && <button type="button" disabled={enviando} onClick={() => postar(route('admin.frota.pneus.alertas.reenviar', e.id))} className={botao}>Reenviar</button>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </AuthenticatedLayout>
  );
}

function Total({ label, valor, ativo, onClick }) {
  return (
    <button type="button" aria-pressed={ativo} onClick={onClick} className={`rounded-lg border bg-white p-3 text-left hover:bg-gray-50 ${ativo ? 'border-rise-600 ring-1 ring-rise-600' : ''}`}>
      <span className="block text-xs text-gray-600">{label}</span>
      <span className="block text-2xl font-bold tabular-nums">{valor}</span>
    </button>
  );
}
