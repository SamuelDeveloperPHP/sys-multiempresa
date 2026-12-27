import { Link } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useMemo, useState } from 'react';
import Visualizador3D from '@/Components/Frota/Visualizador3D';
import { GRAVIDADES, STATUS, corCss, corDoPonto, dataHora, porPeca, prazo } from '@/utils/defeitos3d';

const emAberto = (d) => ['aberto', 'em_andamento'].includes(d.status);

/** Todos os defeitos do veículo no modelo 3D, com o histórico de cada peça. */
export default function DefeitosDoVeiculo({ veiculo }) {
  const [dados, setDados] = useState(null);
  const [erro, setErro] = useState(null);
  const [todos, setTodos] = useState(false);
  const [escolhido, setEscolhido] = useState(null);

  useEffect(() => {
    axios.get(route('admin.frota.defeitos-3d.veiculo', veiculo.id)).then((r) => setDados(r.data))
      .catch((e) => setErro(e?.response?.status === 403 ? 'Você não tem permissão para ver os defeitos 3D.' : 'Não foi possível carregar os defeitos.'));
  }, [veiculo.id]);

  const abertos = dados?.defeitos.filter(emAberto) ?? [];
  const lista = useMemo(() => (dados ? dados.defeitos.filter((d) => (todos ? d.status !== 'cancelado' : emAberto(d))) : []), [dados, todos]);
  // O ponto foi marcado no modelo da época; em outro modelo ele cairia no lugar errado.
  const marcadores = useMemo(() => lista.filter((d) => d.modelo_3d && d.modelo_3d.id === dados?.modelo?.id && (d.parte_nome || d.ponto_modelo))
    .map((d) => ({ id: d.id, cor: corDoPonto(d), parte_nome: d.parte_nome, ponto_modelo: d.ponto_modelo, ponto_local: d.ponto_local })), [lista, dados]);

  if (erro) return <p role="alert" className="vd-box">{erro}</p>;
  if (!dados) return <p className="vd-box">Carregando os defeitos…</p>;
  if (!dados.defeitos.length) return <div className="vd-box"><p><strong>Nenhum defeito apontado neste veículo.</strong></p><p>O motorista aponta pelo app. Pelo painel, use <Link className="underline" href={route('admin.frota.defeitos-3d.index')}>Defeitos 3D</Link>.</p></div>;

  const escolher = (id) => { setEscolhido(id === escolhido ? null : id); document.getElementById(`defeito-${id}`)?.scrollIntoView({ block: 'nearest' }); };
  const foraDoModelo = lista.length - marcadores.length;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2 text-sm">
        {[[false, `Em aberto (${abertos.length})`], [true, `Todos (${dados.defeitos.filter((d) => d.status !== 'cancelado').length})`]].map(([v, nome]) => (
          <button key={nome} type="button" aria-pressed={todos === v} onClick={() => { setTodos(v); setEscolhido(null); }} className={`rounded-lg border px-3 py-1.5 font-medium ${todos === v ? 'border-rise-600 bg-rise-600 text-white' : 'bg-white'}`}>{nome}</button>
        ))}
        <Link className="ml-auto font-medium text-rise-700 hover:underline" href={route('admin.frota.defeitos-3d.index', { veiculo_id: veiculo.id })}>Tratar em Defeitos 3D</Link>
      </div>

      {dados.modelo ? <>
        <Visualizador3D url={dados.modelo.url} chave={dados.modelo.url_chave} marcadores={marcadores} escolhidoId={escolhido} onMarcador={escolher} className="h-[440px]" />
        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs">
          {Object.values(GRAVIDADES).map((g) => <li key={g.label} className="flex items-center gap-1.5"><span className="h-3 w-3 rounded-full" style={{ background: corCss(g.cor) }} />{g.label}</li>)}
          {todos && <li className="flex items-center gap-1.5"><span className="h-3 w-3 rounded-full" style={{ background: corCss(0x22c55e) }} />Resolvido</li>}
        </ul>
      </> : <p className="vd-box">Este veículo não tem modelo 3D. <Link className="underline" href={route('admin.frota.modelos-3d.index')}>Escolher um modelo</Link></p>}
      {dados.modelo && foraDoModelo > 0 && <p className="text-sm text-gray-600">{foraDoModelo === 1 ? '1 defeito não tem' : `${foraDoModelo} defeitos não têm`} ponto neste modelo: foi apontado sem peça ou em outro modelo 3D.</p>}

      {lista.length === 0 && <p className="vd-box">Nenhum defeito em aberto.</p>}
      {porPeca(lista).map((g) => (
        <section key={g.chave} className="rounded-lg border bg-white">
          <h3 className="flex flex-wrap items-baseline justify-between gap-2 border-b px-3 py-2 font-semibold">{g.nome}
            <span className="text-sm font-normal text-gray-600">{g.defeitos.length === 1 ? '1 defeito' : `${g.defeitos.length} defeitos`}{todos && g.defeitos.length > 1 ? `, ${g.abertos} em aberto` : ''}</span>
          </h3>
          <ul className="divide-y">
            {g.defeitos.map((d) => {
              const p = prazo(d);
              return (
                <li key={d.id} id={`defeito-${d.id}`} className={`flex flex-wrap items-start gap-3 px-3 py-2 text-sm ${escolhido === d.id ? 'bg-rise-50' : ''}`}>
                  <button type="button" onClick={() => escolher(d.id)} aria-pressed={escolhido === d.id} className="min-w-0 flex-1 text-left">
                    <span className="flex flex-wrap items-center gap-2">
                      <span className="h-3 w-3 shrink-0 rounded-full" style={{ background: corCss(corDoPonto(d)) }} />
                      <strong>{d.tipo}</strong>
                      <span className={`rounded px-1.5 py-0.5 text-xs font-medium ${STATUS[d.status]?.cls}`}>{STATUS[d.status]?.label}</span>
                      {p && <span className={`text-xs ${p.cls}`}>{p.texto}</span>}
                    </span>
                    <span className="block text-gray-700">{d.descricao}</span>
                    {d.solucao && <span className="block text-gray-700">Feito: {d.solucao}</span>}
                    <span className="block text-xs text-gray-600">{dataHora(d.registrado_em)}{d.usuario ? ` · ${d.usuario}` : ''}{d.fotos.length ? ` · ${d.fotos.length === 1 ? '1 foto' : `${d.fotos.length} fotos`}` : ''}</span>
                  </button>
                  <Link href={route('admin.frota.defeitos-3d.index', { veiculo_id: veiculo.id, abrir: d.id })} className="font-medium text-rise-700 hover:underline">Abrir<span className="sr-only"> defeito {d.id}</span></Link>
                </li>
              );
            })}
          </ul>
        </section>
      ))}
    </div>
  );
}
