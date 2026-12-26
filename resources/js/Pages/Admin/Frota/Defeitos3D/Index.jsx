import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useMemo, useRef, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import SearchableSelect from '@/Components/SearchableSelect';
import Visualizador3D from '@/Components/Frota/Visualizador3D';
import { atualizarAvisosDefeitos3D } from '@/Components/Avisos/useAvisosDefeitos3D';
import { safeLabel } from '@/utils/sanitize';

const STATUS = {
  aberto:       { label: 'Aberto',       cls: 'bg-red-100 text-red-700' },
  em_andamento: { label: 'Em andamento', cls: 'bg-amber-100 text-amber-700' },
  resolvido:    { label: 'Resolvido',    cls: 'bg-green-100 text-green-700' },
  cancelado:    { label: 'Cancelado',    cls: 'bg-gray-200 text-gray-600' },
};
const dataHora = (iso) => (iso ? new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—');
const nomeVeiculo = (v) => (v ? [v.prefixo, v.placa].filter(Boolean).join(' · ') : '—');
const mensagemDeErro = (e, padrao) => {
  if (e?.response?.status === 403) return 'Você não tem permissão para esta ação.';
  const erros = e?.response?.data?.errors;
  return erros ? Object.values(erros).flat().join(' ') : (e?.response?.data?.message || padrao);
};

export default function Defeitos3DIndex({ defeitos, filtros = {}, contagem = {}, naoLidos = 0, veiculos = [], modelos = [], tipos = [] }) {
  const [modo, setModo] = useState('ver'); // ver | novo
  // ?abrir=ID (link do sino de avisos) abre esse defeito; senão, o primeiro da lista.
  const pedido = defeitos.data.find((d) => d.id === Number(filtros.abrir)) ?? null;
  const [selecionadoId, setSelecionadoId] = useState(pedido?.id ?? defeitos.data[0]?.id ?? null);
  const [q, setQ] = useState(filtros.q ?? '');
  // Com o filtro "não lidos", o defeito aberto sai da lista ao ser lido; o detalhe continua na tela.
  const ultimoAberto = useRef(null);

  const selecionado = defeitos.data.find((d) => d.id === selecionadoId)
    ?? (ultimoAberto.current?.id === selecionadoId ? ultimoAberto.current : null);
  if (selecionado) ultimoAberto.current = selecionado;
  const opcoesVeiculos = useMemo(() => veiculos.map((v) => ({
    value: v.id, label: [v.prefixo, v.placa, v.modelo].filter(Boolean).join(' · '),
  })), [veiculos]);

  const filtrar = (extra = {}) => router.get(route('admin.frota.defeitos-3d.index'), {
    q: q || undefined, status: filtros.status || undefined, veiculo_id: filtros.veiculo_id || undefined,
    nao_lidos: filtros.nao_lidos ? 1 : undefined, ...extra,
  }, { preserveState: true, preserveScroll: true, replace: true });

  const primeira = useRef(true);
  useEffect(() => {
    if (primeira.current) { primeira.current = false; return undefined; }
    const t = setTimeout(() => filtrar(), 350);
    return () => clearTimeout(t);
  }, [q]); // eslint-disable-line react-hooks/exhaustive-deps

  const recarregar = () => router.reload({ only: ['defeitos', 'contagem', 'naoLidos'], preserveScroll: true });

  const marcarLido = (d) => axios.patch(route('admin.frota.defeitos-3d.update', d.id), { lido: true })
    .then(() => { recarregar(); atualizarAvisosDefeitos3D(); })
    .catch(() => {});

  const abrir = (d) => {
    setModo('ver');
    setSelecionadoId(d.id);
    if (!d.lido) marcarLido(d);
  };

  // Veio pelo sino: o defeito pedido já abre lido.
  useEffect(() => {
    if (pedido && !pedido.lido) marcarLido(pedido);
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  // Defeito novo registrado (pelo celular ou por outra pessoa): a lista se atualiza sozinha.
  useEffect(() => {
    const aoChegar = () => recarregar();
    window.addEventListener('avisos:defeitos3d', aoChegar);
    return () => window.removeEventListener('avisos:defeitos3d', aoChegar);
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  const Cartao = ({ label, valor, cls, status }) => (
    <button type="button" onClick={() => filtrar({ status: filtros.status === status ? undefined : status })}
      className={`rounded-lg border p-3 text-left transition ${cls} ${status && filtros.status === status ? 'ring-2 ring-rise-500' : ''}`}>
      <p className="text-xs uppercase opacity-70">{label}</p>
      <p className="text-2xl font-bold">{valor ?? 0}</p>
    </button>
  );

  return (
    <AuthenticatedLayout>
      <Head title="Defeitos 3D" />
      <div className="p-4 md:p-6 w-full">
        <header className="mb-4 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h1 className="text-2xl font-bold">Defeitos 3D</h1>
            <p className="text-sm text-gray-500">Defeitos apontados na peça do modelo 3D de cada veículo</p>
          </div>
          <div className="flex gap-2">
            <Link href={route('admin.frota.modelos-3d.index')} className="border border-gray-300 bg-white px-3 py-1.5 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
              <i className="fa-solid fa-cubes mr-1" /> Modelos 3D
            </Link>
            <button type="button" onClick={() => setModo('novo')} className="bg-rise-600 text-white px-3 py-1.5 rounded-lg text-sm font-medium hover:bg-rise-700">
              + Registrar defeito
            </button>
          </div>
        </header>

        <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
          <Cartao label="Abertos" valor={contagem.aberto} cls="bg-red-50 border-red-200" status="aberto" />
          <Cartao label="Em andamento" valor={contagem.em_andamento} cls="bg-amber-50 border-amber-200" status="em_andamento" />
          <Cartao label="Resolvidos" valor={contagem.resolvido} cls="bg-green-50 border-green-200" status="resolvido" />
          <button type="button" onClick={() => filtrar({ nao_lidos: filtros.nao_lidos ? undefined : 1 })}
            className={`rounded-lg border p-3 text-left transition bg-white ${filtros.nao_lidos ? 'ring-2 ring-rise-500' : ''}`}>
            <p className="text-xs uppercase opacity-70">Não lidos</p>
            <p className="text-2xl font-bold">{naoLidos}</p>
          </button>
        </div>

        <div className="flex flex-wrap items-center gap-2 mb-4">
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar por descrição, tipo, prefixo ou placa"
            className="flex-1 min-w-[220px] border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-1 focus:ring-rise-500" />
          <select value={filtros.status ?? ''} onChange={(e) => filtrar({ status: e.target.value || undefined })}
            className="border border-gray-300 rounded-lg px-3 py-2 text-sm" aria-label="Situação">
            <option value="">Todas as situações</option>
            {Object.entries(STATUS).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
          </select>
          <div className="w-full sm:w-72">
            <SearchableSelect value={filtros.veiculo_id ?? ''} options={opcoesVeiculos} placeholder="Todos os veículos"
              onChange={(v) => filtrar({ veiculo_id: v || undefined })} ariaLabel="Veículo" />
          </div>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-5 gap-4">
          <section className="lg:col-span-2 space-y-2">
            {defeitos.data.length === 0 && (
              <div className="bg-white rounded-lg border p-8 text-center text-sm text-gray-500">Nenhum defeito encontrado.</div>
            )}
            {defeitos.data.map((d) => (
              <button key={d.id} type="button" onClick={() => abrir(d)}
                className={`w-full text-left bg-white rounded-lg border p-3 hover:border-rise-400 transition ${modo === 'ver' && d.id === selecionadoId ? 'border-rise-500 ring-1 ring-rise-500' : ''}`}>
                <div className="flex items-center justify-between gap-2">
                  <span className="font-semibold text-gray-800 truncate">
                    {!d.lido && <span className="inline-block w-2 h-2 rounded-full bg-red-500 mr-1.5 align-middle" title="Não lido" />}
                    {nomeVeiculo(d.veiculo)}
                  </span>
                  <span className={`shrink-0 px-2 py-0.5 rounded text-xs ${STATUS[d.status]?.cls ?? 'bg-gray-100'}`}>{STATUS[d.status]?.label ?? d.status}</span>
                </div>
                <p className="text-sm text-gray-700 mt-1">
                  <strong>{d.tipo}</strong>{d.peca ? <> · {d.peca}</> : null}
                </p>
                <p className="text-sm text-gray-500 line-clamp-2">{d.descricao}</p>
                <p className="text-xs text-gray-400 mt-1">
                  #{d.id} · {dataHora(d.registrado_em)}{d.usuario ? ` · ${d.usuario}` : ''}
                  {d.manutencao_id ? <span className="ml-1 text-blue-600"><i className="fa-solid fa-wrench" /> OS aberta</span> : null}
                </p>
              </button>
            ))}

            {defeitos.links?.length > 3 && (
              <nav className="flex flex-wrap justify-center gap-1 pt-2">
                {defeitos.links.map((link, i) => (
                  <Link key={i} href={link.url ?? '#'} preserveScroll preserveState
                    className={`px-3 py-1 rounded text-sm ${link.active ? 'bg-rise-600 text-white' : link.url ? 'bg-white border hover:bg-gray-50' : 'opacity-30 cursor-not-allowed'}`}
                    dangerouslySetInnerHTML={safeLabel(link.label)} />
                ))}
              </nav>
            )}
          </section>

          <section className="lg:col-span-3">
            {modo === 'novo' ? (
              <NovoDefeito veiculos={veiculos} opcoesVeiculos={opcoesVeiculos} modelos={modelos} tipos={tipos}
                veiculoInicial={filtros.veiculo_id ?? ''}
                onCancelar={() => setModo('ver')}
                onSalvo={(id) => { setModo('ver'); setSelecionadoId(id); recarregar(); }} />
            ) : selecionado ? (
              <Detalhe defeito={selecionado} onAlterado={recarregar} />
            ) : (
              <div className="bg-white rounded-lg border p-8 text-center text-sm text-gray-500">
                Escolha um defeito na lista ou registre um novo.
              </div>
            )}
          </section>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}

function Detalhe({ defeito: d, onAlterado }) {
  const [erro, setErro] = useState(null);
  const [salvando, setSalvando] = useState(false);
  useEffect(() => setErro(null), [d.id]);

  const mudarStatus = (status) => {
    setSalvando(true); setErro(null);
    axios.patch(route('admin.frota.defeitos-3d.update', d.id), { status })
      .then(onAlterado)
      .catch((e) => setErro(mensagemDeErro(e, 'Não foi possível mudar a situação.')))
      .finally(() => setSalvando(false));
  };

  const gerarManutencao = () => {
    if (!confirm(`Abrir uma manutenção corretiva no veículo ${d.veiculo?.prefixo ?? ''} para este defeito?`)) return;
    router.post(route('admin.frota.defeitos-3d.manutencao', d.id), {}, {
      preserveScroll: true, preserveState: true,
      onStart: () => setSalvando(true), onFinish: () => setSalvando(false),
    });
  };

  const podeGerar = !d.manutencao_id && ['aberto', 'em_andamento'].includes(d.status);

  return (
    <div className="bg-white rounded-lg border p-3 space-y-3">
      {d.modelo_3d ? (
        <Visualizador3D url={d.modelo_3d.url} chave={d.modelo_3d.url_chave} defeito={d} />
      ) : (
        <div className="rounded-lg border border-dashed p-6 text-center text-sm text-gray-500">
          Este veículo não tem modelo 3D. <Link href={route('admin.frota.modelos-3d.index')} className="text-rise-700 underline">Escolher um modelo</Link>
        </div>
      )}

      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 className="text-lg font-semibold text-gray-800">{d.tipo}{d.peca ? ` · ${d.peca}` : ''}</h2>
          <p className="text-sm text-gray-500">
            {nomeVeiculo(d.veiculo)}{d.veiculo?.modelo ? ` · ${d.veiculo.modelo}` : ''}
            {d.componente ? ` · ${d.componente}` : ''}
          </p>
        </div>
        <span className={`px-2 py-0.5 rounded text-xs ${STATUS[d.status]?.cls ?? 'bg-gray-100'}`}>{STATUS[d.status]?.label ?? d.status}</span>
      </div>

      <p className="text-sm text-gray-700 whitespace-pre-line">{d.descricao}</p>
      <p className="text-xs text-gray-400">Defeito #{d.id} · registrado em {dataHora(d.registrado_em)}{d.usuario ? ` por ${d.usuario}` : ''}</p>

      {erro && <p className="text-sm text-red-700 bg-red-50 border border-red-200 rounded px-3 py-2">{erro}</p>}

      <div className="flex flex-wrap items-center gap-2 border-t pt-3">
        <label className="text-sm text-gray-600" htmlFor="situacao-defeito">Situação</label>
        <select id="situacao-defeito" value={d.status} disabled={salvando} onChange={(e) => mudarStatus(e.target.value)}
          className="border border-gray-300 rounded-lg px-2 py-1.5 text-sm">
          {Object.entries(STATUS).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
        </select>
        <div className="flex-1" />
        {d.manutencao_id && d.veiculo && (
          <Link href={route('admin.frota.veiculos.show', d.veiculo.id)} className="px-3 py-1.5 text-sm text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
            <i className="fa-solid fa-wrench mr-1" /> Ver manutenção no veículo
          </Link>
        )}
        {podeGerar && (
          <button type="button" onClick={gerarManutencao} disabled={salvando}
            className="px-3 py-1.5 text-sm font-medium text-white bg-rise-600 rounded-lg hover:bg-rise-700 disabled:opacity-50">
            <i className="fa-solid fa-screwdriver-wrench mr-1" /> Gerar manutenção
          </button>
        )}
      </div>
    </div>
  );
}

function NovoDefeito({ veiculos, opcoesVeiculos, modelos, tipos, veiculoInicial, onCancelar, onSalvo }) {
  const [veiculoId, setVeiculoId] = useState(veiculoInicial);
  const [ponto, setPonto] = useState(null);
  const [pecas, setPecas] = useState({});
  const [tipo, setTipo] = useState('');
  const [descricao, setDescricao] = useState('');
  const [erro, setErro] = useState(null);
  const [salvando, setSalvando] = useState(false);

  const veiculo = veiculos.find((v) => String(v.id) === String(veiculoId)) ?? null;
  const modelo = modelos.find((m) => m.id === veiculo?.modelo_3d_id) ?? null;
  const peca = ponto?.parte_nome ? (pecas[ponto.parte_nome] ?? null) : null;

  useEffect(() => {
    setPonto(null); setPecas({});
    if (!modelo) return;
    axios.get(route('admin.frota.defeitos-3d.modelos.pecas', modelo.id))
      .then((r) => setPecas(r.data.pecas ?? {}))
      .catch(() => {});
  }, [modelo?.id]); // eslint-disable-line react-hooks/exhaustive-deps

  const salvar = (e) => {
    e.preventDefault();
    setSalvando(true); setErro(null);
    axios.post(route('admin.frota.defeitos-3d.store'), {
      veiculo_id: veiculoId, tipo, descricao,
      parte_nome: ponto?.parte_nome ?? null,
      componente: peca?.componente ?? null,
      ponto_modelo: ponto?.ponto_modelo ?? null,
      ponto_local: ponto?.ponto_local ?? null,
    })
      .then((r) => onSalvo(r.data.defeito.id))
      .catch((er) => setErro(mensagemDeErro(er, 'Não foi possível registrar o defeito.')))
      .finally(() => setSalvando(false));
  };

  return (
    <form onSubmit={salvar} className="bg-white rounded-lg border p-3 space-y-3">
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-semibold text-gray-800">Registrar defeito</h2>
        <button type="button" onClick={onCancelar} className="text-sm text-gray-500 hover:text-gray-700">Cancelar</button>
      </div>

      <div>
        <label className="block text-sm text-gray-600 mb-1">Veículo</label>
        <SearchableSelect value={veiculoId} options={opcoesVeiculos} onChange={setVeiculoId} placeholder="Escolha o veículo" ariaLabel="Veículo do defeito" />
      </div>

      {veiculo && (modelo ? (
        <>
          <Visualizador3D url={modelo.url} chave={modelo.url_chave} selecionavel onSelecionar={setPonto} className="h-[400px]" />
          <p className="text-sm">
            {ponto
              ? <>Peça: <strong>{peca?.rotulo ?? ponto.parte_nome?.replaceAll('_', ' ')}</strong>{peca?.componente ? ` · ${peca.componente}` : ''}</>
              : <span className="text-gray-500">Toque na peça com defeito. Sem modelo, o defeito pode ser registrado só com a descrição.</span>}
          </p>
        </>
      ) : (
        <div className="rounded-lg border border-dashed p-4 text-sm text-gray-500">
          Este veículo ainda não tem modelo 3D: o defeito fica só com a descrição.{' '}
          <Link href={route('admin.frota.modelos-3d.index')} className="text-rise-700 underline">Escolher um modelo</Link>
        </div>
      ))}

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div>
          <label className="block text-sm text-gray-600 mb-1" htmlFor="tipo-defeito">Tipo</label>
          <input id="tipo-defeito" list="tipos-defeito" value={tipo} onChange={(e) => setTipo(e.target.value)} required maxLength={80}
            className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="Ex.: Amassado" />
          <datalist id="tipos-defeito">{tipos.map((t) => <option key={t} value={t} />)}</datalist>
        </div>
        <div className="sm:col-span-2">
          <label className="block text-sm text-gray-600 mb-1" htmlFor="descricao-defeito">Descrição</label>
          <textarea id="descricao-defeito" value={descricao} onChange={(e) => setDescricao(e.target.value)} required rows={3} maxLength={5000}
            className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="O que foi visto, quando, gravidade…" />
        </div>
      </div>

      {erro && <p className="text-sm text-red-700 bg-red-50 border border-red-200 rounded px-3 py-2">{erro}</p>}

      <div className="flex justify-end">
        <button type="submit" disabled={salvando || !veiculoId}
          className="px-4 py-2 text-sm font-medium text-white bg-rise-600 rounded-lg hover:bg-rise-700 disabled:opacity-50">
          {salvando ? 'Salvando…' : 'Registrar defeito'}
        </button>
      </div>
    </form>
  );
}
