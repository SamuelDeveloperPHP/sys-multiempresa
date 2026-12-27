import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import AbasPneus from '@/Components/Frota/AbasPneus';
import { safeLabel } from '@/utils/sanitize';

const inteiro = (v) => (v == null ? '—' : Number(v).toLocaleString('pt-BR'));
const reais = (v, casas = 2) => (v == null ? '—' : `R$ ${Number(v).toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas })}`);
const un = (u) => (u === 'hr' ? 'h' : 'km');
const campo = 'mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-rise-500';
const elo = 'font-medium text-rise-700 hover:underline';

export default function PneusIndicadores({ linhas, totais, base, periodo, filtros, grupos, motivos, opcoes }) {
  const { errors } = usePage().props;
  const [datas, setDatas] = useState({ de: filtros.de, ate: filtros.ate });
  const limpos = (f) => Object.fromEntries(Object.entries(f).filter(([, v]) => v));
  const ir = (extra) => router.get(route('admin.frota.pneus.indicadores.index'), limpos({ ...filtros, ...extra }), { preserveState: true, preserveScroll: true });
  const porVida = filtros.agrupar === 'vida';
  const fora = Object.entries(base.fora);
  const colunas = [['nome', grupos[filtros.agrupar]], ['pneus', 'Pneus'], ['custo', 'Custo'], ['rodado', 'Rodado'], ['cpk', 'Custo por km ou hora'],
    ...(porVida ? [['rendimento', 'Rendimento médio']] : [])];
  const ordenar = (c) => ir({ ordenar: c, direcao: filtros.ordenar === c ? (filtros.direcao === 'asc' ? 'desc' : 'asc') : c === 'nome' ? 'asc' : 'desc' });

  return (
    <AuthenticatedLayout>
      <Head title="Indicadores de pneus" />
      <div className="w-full p-4 md:p-6">
        <header className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h1 className="text-2xl font-bold">Indicadores de pneus</h1>
          {/* Link comum: o Inertia não baixa arquivos. */}
          <a href={route('admin.frota.pneus.indicadores.exportar', limpos(filtros))} className="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-gray-50">Exportar planilha</a>
        </header>
        <AbasPneus atual="Indicadores" />

        <section aria-label="Filtros" className="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Escolha rotulo="Agrupar por" valor={filtros.agrupar} opcoes={Object.entries(grupos)} aoMudar={(v) => ir({ agrupar: v, ordenar: null, direcao: null })} />
          <Escolha rotulo="Marca" vazio="Todas" valor={filtros.marca} opcoes={comAtual(opcoes.marcas, filtros.marca)} aoMudar={(v) => ir({ marca: v })} />
          <Escolha rotulo="Medida" vazio="Todas" valor={filtros.medida} opcoes={comAtual(opcoes.medidas, filtros.medida)} aoMudar={(v) => ir({ medida: v })} />
          <Escolha rotulo="Situação" vazio="Todas" valor={filtros.situacao} opcoes={[['ativos', 'Em uso ou estoque'], ['sucata', 'Sucateados']]} aoMudar={(v) => ir({ situacao: v })} />
        </section>

        <section className="mb-8">
          <h2 className="text-lg font-bold">Custo e rodagem desde a compra</h2>
          <p className="mb-2 text-sm text-gray-600">
            {inteiro(base.na_conta)} de {inteiro(base.total)} {base.total === 1 ? 'pneu entra' : 'pneus entram'} na conta.
            {fora.length > 0 && <> Ficam fora: {fora.map(([m, n]) => `${inteiro(n)} ${motivos[m]}`).join(', ')}.</>}
            {porVida && ' Vida que ainda não rodou não aparece, nem o custo dela.'}
          </p>
          <div className="overflow-x-auto rounded-lg border bg-white">
            {linhas.data.length === 0 ? <p className="px-3 py-8 text-center text-sm text-gray-500">Nenhum pneu com custo e rodagem completos nestes filtros.</p> : (
              <table className="w-full text-sm">
                <thead className="bg-gray-50"><tr>
                  {colunas.map(([c, nome], i) => (
                    <th key={c} scope="col" aria-sort={filtros.ordenar === c ? (filtros.direcao === 'asc' ? 'ascending' : 'descending') : undefined} className={`px-3 py-2 ${i ? 'text-right' : 'text-left'}`}>
                      <button type="button" onClick={() => ordenar(c)} className="font-semibold hover:underline">{nome}{filtros.ordenar === c && <span aria-hidden="true"> {filtros.direcao === 'asc' ? '↑' : '↓'}</span>}</button>
                    </th>
                  ))}
                </tr></thead>
                <tbody className="divide-y tabular-nums">
                  {linhas.data.map((l, i) => (
                    // Uma linha mais forte separa os grupos em km dos grupos em horas.
                    <tr key={`${l.unidade}-${l.grupo}`} className={i && l.unidade !== linhas.data[i - 1].unidade ? 'border-t-2 border-gray-300' : ''}>
                      <td className="px-3 py-2"><Nome linha={l} agrupar={filtros.agrupar} /></td>
                      <Valores linha={l} />
                      {porVida && <td className="px-3 py-2 text-right">{l.rendimento == null ? '—' : <>{inteiro(l.rendimento)} {un(l.unidade)}<span className="block text-xs text-gray-600">{inteiro(l.encerradas)} {l.encerradas === 1 ? 'vida encerrada' : 'vidas encerradas'}</span></>}</td>}
                    </tr>
                  ))}
                </tbody>
                <tfoot className="border-t-2 bg-gray-50 font-semibold tabular-nums">
                  {totais.map((t) => <tr key={t.unidade}><td className="px-3 py-2">Total{totais.length > 1 && ` em ${t.unidade === 'hr' ? 'horas' : 'km'}`}</td><Valores linha={t} />{porVida && <td />}</tr>)}
                </tfoot>
              </table>
            )}
          </div>
          {linhas.last_page > 1 && (
            <nav aria-label="Páginas" className="mt-3 flex flex-wrap gap-1">
              {linhas.links.map((l, i) => <Link key={i} href={l.url ?? '#'} preserveScroll className={`rounded border px-3 py-1 text-sm ${l.active ? 'bg-rise-600 text-white' : 'bg-white'} ${l.url ? '' : 'pointer-events-none opacity-40'}`} dangerouslySetInnerHTML={safeLabel(l.label)} />)}
            </nav>
          )}
        </section>

        <section>
          <h2 className="mb-2 text-lg font-bold">Serviços e sucateamento no período</h2>
          <form onSubmit={(e) => { e.preventDefault(); ir(datas); }} className="mb-3 flex flex-wrap items-end gap-3">
            <label className="text-sm font-medium">De<input type="date" required value={datas.de} max={datas.ate} onChange={(e) => setDatas({ ...datas, de: e.target.value })} className={campo} /></label>
            <label className="text-sm font-medium">Até<input type="date" required value={datas.ate} min={datas.de} onChange={(e) => setDatas({ ...datas, ate: e.target.value })} className={campo} /></label>
            <button type="submit" className="rounded-lg bg-rise-600 px-4 py-2 text-sm font-medium text-white hover:bg-rise-700">Aplicar</button>
            {(errors.de || errors.ate) && <p role="alert" className="w-full text-sm text-red-700">{errors.de ?? errors.ate}</p>}
          </form>
          <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
            <Servico nome="Recapagens" dados={periodo.recapagens} />
            <Servico nome="Consertos" dados={periodo.consertos} />
            <Cartao nome="Taxa de sucateamento" valor={periodo.taxa_sucateamento == null ? '—' : `${Number(periodo.taxa_sucateamento).toLocaleString('pt-BR')}%`}>
              {inteiro(periodo.sucateados)} {periodo.sucateados === 1 ? 'sucateado' : 'sucateados'} entre {inteiro(periodo.em_servico)} em serviço no período
            </Cartao>
          </div>
        </section>
      </div>
    </AuthenticatedLayout>
  );
}

// Um endereço salvo pode trazer outra grafia da mesma marca ou medida.
const comAtual = (lista, atual) => (!atual || lista.includes(atual) ? lista : [atual, ...lista]).map((v) => [v, v]);

function Escolha({ rotulo, vazio, valor, opcoes, aoMudar }) {
  return (
    <label className="text-sm font-medium">{rotulo}
      <select value={valor ?? ''} onChange={(e) => aoMudar(e.target.value)} className={campo}>
        {vazio && <option value="">{vazio}</option>}
        {opcoes.map(([v, nome]) => <option key={v} value={v}>{nome}</option>)}
      </select>
    </label>
  );
}

function Nome({ linha, agrupar }) {
  const rota = {
    pneu: () => route('admin.frota.pneus.show', linha.grupo),
    veiculo: () => (!linha.grupo || linha.nome === 'Veículo removido' ? null : route('admin.frota.veiculos.show', linha.grupo)),
    medida: () => (linha.grupo ? route('admin.frota.pneus.index', { medida: linha.nome }) : null),
  }[agrupar]?.();
  return rota ? <Link href={rota} className={elo}>{linha.nome}</Link> : linha.nome;
}

function Valores({ linha }) {
  return <>
    <td className="px-3 py-2 text-right">{inteiro(linha.pneus)}</td>
    <td className="whitespace-nowrap px-3 py-2 text-right">{reais(linha.custo)}</td>
    <td className="whitespace-nowrap px-3 py-2 text-right">{inteiro(linha.rodado)} {un(linha.unidade)}</td>
    <td className="whitespace-nowrap px-3 py-2 text-right">{reais(linha.cpk, 4)}/{un(linha.unidade)}</td>
  </>;
}

function Servico({ nome, dados }) {
  return (
    <Cartao nome={nome} valor={reais(dados.total)}>
      {inteiro(dados.quantidade)} no período{dados.medio != null && `, em média ${reais(dados.medio)}`}
      {dados.sem_valor > 0 && <span className="block text-amber-800">{inteiro(dados.sem_valor)} sem valor informado, fora da média</span>}
    </Cartao>
  );
}

function Cartao({ nome, valor, children }) {
  return (
    <div className="rounded-lg border bg-white p-4">
      <h3 className="text-sm text-gray-600">{nome}</h3>
      <p className="text-2xl font-bold tabular-nums">{valor}</p>
      <p className="text-sm text-gray-600">{children}</p>
    </div>
  );
}
