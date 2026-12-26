import { Head, Link } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AbasPneus from '@/Components/Frota/AbasPneus';
import { SEVERIDADES } from '@/Components/Frota/Severidade';

const ESTADOS = { montado: 'Montados', estoque: 'Em estoque', recapadora: 'Na recapadora', conserto: 'Em conserto', sucata: 'Sucateados' };
const alertas = (filtros) => route('admin.frota.pneus.alertas.index', filtros);
const elo = 'font-medium text-rise-700 hover:underline';

export default function PneusPainel({ estados, alertas: tipos, reconhecidos, veiculos, estoque, posicoes_vazias, sem_medicao }) {
  const soma = (s) => tipos.reduce((t, a) => t + a[s], 0);
  const comAlerta = tipos.filter((a) => a.critico + a.atencao + a.informativo > 0)
    .sort((a, b) => b.critico - a.critico || b.atencao - a.atencao || b.informativo - a.informativo);
  const semAlerta = tipos.filter((a) => !comAlerta.includes(a)).map((a) => a.nome);

  return (
    <AuthenticatedLayout>
      <Head title="Painel de pneus" />
      <div className="w-full p-4 md:p-6">
        <h1 className="mb-3 text-2xl font-bold">Painel de pneus</h1>
        <AbasPneus atual="Painel" />

        <section aria-label="Situação dos pneus" className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-5">
          {Object.entries(ESTADOS).map(([k, nome]) => (
            <Link key={k} href={route('admin.frota.pneus.index', { situacao: k })} className="rounded-lg border bg-white p-3 hover:bg-gray-50">
              <span className="block text-xs text-gray-600">{nome}</span>
              <span className="block text-2xl font-bold tabular-nums">{estados[k] ?? 0}</span>
            </Link>
          ))}
        </section>

        <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
          <Bloco titulo="Alertas pendentes" className="xl:col-span-2" acao={reconhecidos > 0 && <Link href={alertas({ situacao: 'reconhecidos' })} className={elo}>{reconhecidos} já {reconhecidos === 1 ? 'reconhecido' : 'reconhecidos'}</Link>}>
            {comAlerta.length === 0 ? <Vazio>Nenhum alerta pendente.</Vazio> : (
              <Tabela colunas={['Tipo', ...Object.values(SEVERIDADES).map((s) => s.label)]} numericas={3}>
                {comAlerta.map((a) => (
                  <tr key={a.tipo}>
                    <td className="px-3 py-2"><Link href={alertas({ tipo: a.tipo })} className={elo}>{a.nome}</Link></td>
                    {Object.keys(SEVERIDADES).map((s) => (
                      <td key={s} className="px-3 py-2 text-right tabular-nums">
                        {a[s] > 0 ? <Link href={alertas({ tipo: a.tipo, severidade: s })} className={`inline-block min-w-[2.25rem] rounded px-2 py-0.5 text-center font-semibold hover:underline ${SEVERIDADES[s].cls}`}>{a[s]}</Link> : <span className="px-2 text-gray-400">0</span>}
                      </td>
                    ))}
                  </tr>
                ))}
                <tr className="bg-gray-50 font-semibold">
                  <td className="px-3 py-2">Total</td>
                  {Object.keys(SEVERIDADES).map((s) => <td key={s} className="px-3 py-2 text-right tabular-nums"><Link href={alertas({ severidade: s })} className="px-2 hover:underline">{soma(s)}</Link></td>)}
                </tr>
              </Tabela>
            )}
            {comAlerta.length > 0 && semAlerta.length > 0 && <p className="border-t px-3 py-2 text-xs text-gray-600">Sem pendências em: {semAlerta.join(', ')}.</p>}
          </Bloco>

          <Bloco titulo="Veículos que pedem atenção">
            {veiculos.length === 0 ? <Vazio>Nenhum veículo com alerta crítico ou de atenção.</Vazio> : (
              <Tabela colunas={['Veículo', 'Crítico', 'Atenção']} numericas={2}>
                {veiculos.map((v) => (
                  <tr key={v.id}>
                    <td className="px-3 py-2"><Link href={alertas({ veiculo: v.id })} className={elo}>{v.prefixo}</Link></td>
                    <td className={`px-3 py-2 text-right tabular-nums ${v.critico ? 'font-semibold text-red-700' : 'text-gray-400'}`}>{v.critico}</td>
                    <td className={`px-3 py-2 text-right tabular-nums ${v.atencao ? 'font-semibold text-amber-800' : 'text-gray-400'}`}>{v.atencao}</td>
                  </tr>
                ))}
              </Tabela>
            )}
          </Bloco>

          <Bloco titulo="Estoque por medida" acao={<Link href={route('admin.frota.pneus.regras.index')} className={elo}>Definir mínimos</Link>}>
            {estoque.length === 0 ? <Vazio>Nenhum pneu em estoque.</Vazio> : (
              <Tabela colunas={['Medida', 'Saldo', 'Mínimo']} numericas={2}>
                {estoque.map((e) => (
                  <tr key={e.medida ?? 'sem'}>
                    <td className="px-3 py-2">{e.medida ? <Link href={route('admin.frota.pneus.index', { situacao: 'estoque', medida: e.medida })} className={elo}>{e.medida}</Link> : 'Sem medida informada'}</td>
                    <td className={`px-3 py-2 text-right tabular-nums ${e.minimo != null && e.saldo < e.minimo ? 'font-semibold text-red-700' : ''}`}>{e.saldo}</td>
                    <td className="px-3 py-2 text-right tabular-nums text-gray-600">{e.minimo ?? '—'}</td>
                  </tr>
                ))}
              </Tabela>
            )}
          </Bloco>

          <Bloco titulo={`Posições sem pneu (${posicoes_vazias.total})`}>
            {posicoes_vazias.total === 0 ? <Vazio>Todos os veículos com pneus controlados estão completos.</Vazio> : (
              <ListaVeiculos lista={posicoes_vazias} detalhe={(v) => v.posicoes.join(', ')} />
            )}
          </Bloco>

          <Bloco titulo={`Veículos sem medição (${sem_medicao.total})`}>
            {sem_medicao.total === 0 ? <Vazio>Todos os veículos com pneus têm km ou horas registrados.</Vazio> : <>
              <p className="border-b px-3 py-2 text-sm text-gray-600">Sem km ou horas do veículo, não dá para calcular o rodado e o CPK dos pneus.</p>
              <ListaVeiculos lista={sem_medicao} />
            </>}
          </Bloco>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}

function Bloco({ titulo, acao, className = '', children }) {
  return (
    <section className={className}>
      <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2 text-sm"><h2 className="text-lg font-bold">{titulo}</h2>{acao}</div>
      <div className="overflow-x-auto rounded-lg border bg-white">{children}</div>
    </section>
  );
}

function Tabela({ colunas, numericas, children }) {
  return (
    <table className="w-full text-sm">
      <thead className="bg-gray-50 text-left"><tr>{colunas.map((c, i) => <th key={c} scope="col" className={`px-3 py-2 ${i >= colunas.length - numericas ? 'text-right' : ''}`}>{c}</th>)}</tr></thead>
      <tbody className="divide-y">{children}</tbody>
    </table>
  );
}

function ListaVeiculos({ lista, detalhe }) {
  return (
    <ul className="divide-y text-sm">
      {lista.veiculos.map((v) => (
        <li key={v.id} className="flex flex-wrap justify-between gap-x-4 px-3 py-2">
          <Link href={route('admin.frota.veiculos.show', v.id)} className={elo}>{v.prefixo}</Link>
          {detalhe && <span className="text-gray-600">{detalhe(v)}</span>}
        </li>
      ))}
      {lista.mais > 0 && <li className="px-3 py-2 text-gray-600">E mais {lista.mais} {lista.mais === 1 ? 'veículo' : 'veículos'}.</li>}
    </ul>
  );
}

function Vazio({ children }) {
  return <p className="px-3 py-6 text-center text-sm text-gray-500">{children}</p>;
}
