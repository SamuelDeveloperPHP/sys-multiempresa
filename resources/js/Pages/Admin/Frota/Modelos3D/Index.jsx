import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useMemo, useRef, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Visualizador3D from '@/Components/Frota/Visualizador3D';

const mb = (bytes) => `${(Number(bytes || 0) / 1048576).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} MB`;
const mensagemDeErro = (e, padrao) => {
  if (e?.response?.status === 403) return e.response.data?.message && e.response.data.message !== 'This action is unauthorized.'
    ? e.response.data.message : 'Você não tem permissão para esta ação.';
  if (e?.response?.status === 413) return 'O arquivo é grande demais para o servidor.';
  const erros = e?.response?.data?.errors;
  return erros ? Object.values(erros).flat().join(' ') : (e?.response?.data?.message || padrao);
};

export default function Modelos3DIndex({ modelos = [], veiculos = [], tamanhoMaximo }) {
  const [selecionadoId, setSelecionadoId] = useState(modelos[0]?.id ?? null);
  const [enviando, setEnviando] = useState(false);
  const selecionado = modelos.find((m) => m.id === selecionadoId) ?? null;

  useEffect(() => {
    if (selecionadoId && !modelos.some((m) => m.id === selecionadoId)) setSelecionadoId(modelos[0]?.id ?? null);
  }, [modelos, selecionadoId]);

  const recarregar = () => router.reload({ only: ['modelos', 'veiculos'], preserveScroll: true });

  const excluir = (m) => {
    const emUso = veiculos.filter((v) => v.modelo_3d_id === m.id).length;
    if (!confirm(`Excluir o modelo "${m.nome}"?${emUso ? ` ${emUso} veículo(s) ficarão sem modelo 3D.` : ''}`)) return;
    axios.delete(route('admin.frota.modelos-3d.destroy', m.id))
      .then(recarregar)
      .catch((e) => alert(mensagemDeErro(e, 'Não foi possível excluir o modelo.')));
  };

  return (
    <AuthenticatedLayout>
      <Head title="Modelos 3D" />
      <div className="p-4 md:p-6 w-full space-y-6">
        <header className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h1 className="text-2xl font-bold">Modelos 3D</h1>
            <p className="text-sm text-gray-500">Biblioteca de modelos (padrão e da empresa), nomes das peças e modelo de cada veículo</p>
          </div>
          <div className="flex gap-2">
            <Link href={route('admin.frota.defeitos-3d.index')} className="border border-gray-300 bg-white px-3 py-1.5 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
              <i className="fa-solid fa-cube mr-1" /> Defeitos 3D
            </Link>
            <button type="button" onClick={() => setEnviando((v) => !v)} className="bg-rise-600 text-white px-3 py-1.5 rounded-lg text-sm font-medium hover:bg-rise-700">
              + Enviar modelo
            </button>
          </div>
        </header>

        {enviando && (
          <EnviarModelo tamanhoMaximo={tamanhoMaximo} onCancelar={() => setEnviando(false)}
            onEnviado={(id) => { setEnviando(false); setSelecionadoId(id); recarregar(); }} />
        )}

        <div className="grid grid-cols-1 lg:grid-cols-5 gap-4">
          <section className="lg:col-span-2 space-y-2">
            {modelos.length === 0 && (
              <div className="bg-white rounded-lg border p-8 text-center text-sm text-gray-500">
                Nenhum modelo na biblioteca. Envie um arquivo GLB ou peça ao administrador para importar os modelos padrão.
              </div>
            )}
            {modelos.map((m) => {
              const emUso = veiculos.filter((v) => v.modelo_3d_id === m.id).length;
              return (
                <div key={m.id} className={`bg-white rounded-lg border p-3 ${m.id === selecionadoId ? 'border-rise-500 ring-1 ring-rise-500' : ''}`}>
                  <button type="button" onClick={() => setSelecionadoId(m.id)} className="w-full text-left">
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-semibold text-gray-800">{m.nome}</span>
                      <span className={`px-2 py-0.5 rounded text-xs ${m.padrao ? 'bg-slate-100 text-slate-700' : 'bg-blue-100 text-blue-700'}`}>
                        {m.padrao ? 'Padrão' : 'Da empresa'}
                      </span>
                    </div>
                    {m.descricao && <p className="text-sm text-gray-500 mt-0.5">{m.descricao}</p>}
                    <p className="text-xs text-gray-400 mt-1">{m.pecas} peças · {mb(m.tamanho_bytes)} · {emUso} veículo(s)</p>
                  </button>
                  {m.proprio && (
                    <div className="text-right mt-1">
                      <button type="button" onClick={() => excluir(m)} className="text-xs text-red-700 hover:underline">Excluir</button>
                    </div>
                  )}
                </div>
              );
            })}
          </section>

          <section className="lg:col-span-3">
            {selecionado
              ? <Pecas key={selecionado.id} modelo={selecionado} />
              : <div className="bg-white rounded-lg border p-8 text-center text-sm text-gray-500">Escolha um modelo.</div>}
          </section>
        </div>

        <Veiculos veiculos={veiculos} modelos={modelos} />
      </div>
    </AuthenticatedLayout>
  );
}

function EnviarModelo({ tamanhoMaximo, onCancelar, onEnviado }) {
  const [nome, setNome] = useState('');
  const [descricao, setDescricao] = useState('');
  const [arquivo, setArquivo] = useState(null);
  const [progresso, setProgresso] = useState(null);
  const [erro, setErro] = useState(null);

  const enviar = (e) => {
    e.preventDefault();
    if (arquivo && arquivo.size > tamanhoMaximo) { setErro(`O arquivo passa de ${mb(tamanhoMaximo)}.`); return; }
    const dados = new FormData();
    dados.append('nome', nome);
    if (descricao) dados.append('descricao', descricao);
    dados.append('arquivo', arquivo);
    setErro(null); setProgresso(0);
    axios.post(route('admin.frota.modelos-3d.store'), dados, {
      onUploadProgress: (p) => setProgresso(p.total ? Math.round((p.loaded / p.total) * 100) : null),
    })
      .then((r) => onEnviado(r.data.modelo.id))
      .catch((er) => setErro(mensagemDeErro(er, 'Não foi possível enviar o modelo.')))
      .finally(() => setProgresso(null));
  };

  return (
    <form onSubmit={enviar} className="bg-white rounded-lg border p-4 space-y-3">
      <h2 className="font-semibold text-gray-800">Enviar modelo da empresa</h2>
      <p className="text-sm text-gray-500">
        Arquivo GLB (glTF binário) de até {mb(tamanhoMaximo)}. Cada objeto do arquivo vira uma peça; o nome das peças pode ser trocado depois.
        O modelo fica visível só para esta empresa.
      </p>
      <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
        <input value={nome} onChange={(e) => setNome(e.target.value)} required maxLength={120} placeholder="Nome (ex.: Caminhão basculante)"
          className="border border-gray-300 rounded-lg px-3 py-2 text-sm" aria-label="Nome do modelo" />
        <input value={descricao} onChange={(e) => setDescricao(e.target.value)} maxLength={2000} placeholder="Descrição (opcional)"
          className="border border-gray-300 rounded-lg px-3 py-2 text-sm" aria-label="Descrição do modelo" />
        <input type="file" accept=".glb,model/gltf-binary" required onChange={(e) => setArquivo(e.target.files?.[0] ?? null)}
          className="text-sm" aria-label="Arquivo GLB" />
      </div>
      {progresso !== null && (
        <div className="h-2 bg-gray-100 rounded"><div className="h-2 bg-rise-600 rounded" style={{ width: `${progresso}%` }} /></div>
      )}
      {erro && <p className="text-sm text-red-700 bg-red-50 border border-red-200 rounded px-3 py-2">{erro}</p>}
      <div className="flex justify-end gap-2">
        <button type="button" onClick={onCancelar} className="px-3 py-1.5 text-sm text-gray-600 hover:text-gray-800">Cancelar</button>
        <button type="submit" disabled={progresso !== null} className="px-4 py-1.5 text-sm font-medium text-white bg-rise-600 rounded-lg hover:bg-rise-700 disabled:opacity-50">
          {progresso !== null ? 'Enviando…' : 'Enviar'}
        </button>
      </div>
    </form>
  );
}

function Pecas({ modelo }) {
  const [nomes, setNomes] = useState(modelo.nomes ?? {});
  const [editados, setEditados] = useState({});
  const [peca, setPeca] = useState(null);
  const [filtro, setFiltro] = useState('');
  const [aviso, setAviso] = useState(null);
  const [salvando, setSalvando] = useState(false);
  const linhas = useRef({});

  const lista = useMemo(() => Object.entries(nomes)
    .map(([parte, n]) => ({ parte, ...n, ...(editados[parte] ?? {}) }))
    .filter((p) => !filtro || `${p.rotulo} ${p.componente ?? ''} ${p.parte}`.toLowerCase().includes(filtro.toLowerCase()))
    // ordena pelo nome salvo: a linha não pula de lugar enquanto o nome é digitado
    .sort((a, b) => nomes[a.parte].rotulo.localeCompare(nomes[b.parte].rotulo, 'pt-BR')), [nomes, editados, filtro]);

  const editar = (parte, campo, valor) => setEditados((atual) => ({
    ...atual, [parte]: { rotulo: nomes[parte].rotulo, componente: nomes[parte].componente ?? '', ...(atual[parte] ?? {}), [campo]: valor },
  }));

  const escolherNoModelo = ({ parte_nome }) => {
    setPeca(parte_nome);
    setFiltro('');
    setTimeout(() => linhas.current[parte_nome]?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }), 50);
  };

  const salvar = () => {
    const pecas = Object.entries(editados)
      .filter(([, n]) => n.rotulo?.trim())
      .map(([parte, n]) => ({ parte_nome: parte, rotulo: n.rotulo.trim(), componente: n.componente?.trim() || null }));
    if (!pecas.length) return;
    setSalvando(true); setAviso(null);
    axios.put(route('admin.frota.modelos-3d.pecas.update', modelo.id), { pecas })
      .then((r) => { setNomes(r.data.pecas); setEditados({}); setAviso({ ok: true, texto: 'Nomes salvos.' }); })
      .catch((e) => setAviso({ ok: false, texto: mensagemDeErro(e, 'Não foi possível salvar os nomes.') }))
      .finally(() => setSalvando(false));
  };

  const alterados = Object.keys(editados).length;

  return (
    <div className="bg-white rounded-lg border p-3 space-y-3">
      <Visualizador3D url={modelo.url} chave={modelo.url_chave} destaque={peca} selecionavel onSelecionar={escolherNoModelo} className="h-[380px]" />

      <div className="flex flex-wrap items-center gap-2">
        <h2 className="font-semibold text-gray-800 mr-auto">Peças de {modelo.nome}</h2>
        <input value={filtro} onChange={(e) => setFiltro(e.target.value)} placeholder="Buscar peça"
          className="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-48" aria-label="Buscar peça" />
        <button type="button" onClick={salvar} disabled={!alterados || salvando}
          className="px-3 py-1.5 text-sm font-medium text-white bg-rise-600 rounded-lg hover:bg-rise-700 disabled:opacity-40">
          {salvando ? 'Salvando…' : `Salvar nomes${alterados ? ` (${alterados})` : ''}`}
        </button>
      </div>
      {modelo.padrao && (
        <p className="text-xs text-gray-500">Modelo padrão: os nomes que você trocar valem só para esta empresa.</p>
      )}
      {aviso && <p className={`text-sm rounded px-3 py-2 border ${aviso.ok ? 'text-green-700 bg-green-50 border-green-200' : 'text-red-700 bg-red-50 border-red-200'}`}>{aviso.texto}</p>}

      <div className="max-h-80 overflow-y-auto border rounded">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-left sticky top-0">
            <tr>
              <th className="px-3 py-2">Nome da peça</th>
              <th className="px-3 py-2">Componente / sistema</th>
            </tr>
          </thead>
          <tbody className="divide-y">
            {lista.map((p) => (
              <tr key={p.parte} ref={(el) => { linhas.current[p.parte] = el; }}
                onClick={() => setPeca(p.parte)}
                className={`cursor-pointer ${p.parte === peca ? 'bg-green-50' : 'hover:bg-gray-50'}`}>
                <td className="px-3 py-1.5">
                  <input value={p.rotulo} onChange={(e) => editar(p.parte, 'rotulo', e.target.value)} maxLength={191}
                    className="w-full border border-transparent hover:border-gray-300 focus:border-rise-500 rounded px-2 py-1" aria-label={`Nome da peça ${p.parte}`} />
                  {p.proprio && <span className="ml-2 text-[11px] text-blue-600">nome da empresa</span>}
                </td>
                <td className="px-3 py-1.5">
                  <input value={p.componente ?? ''} onChange={(e) => editar(p.parte, 'componente', e.target.value)} maxLength={120} placeholder="Ex.: Suspensão"
                    className="w-full border border-transparent hover:border-gray-300 focus:border-rise-500 rounded px-2 py-1" aria-label={`Componente da peça ${p.parte}`} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function Veiculos({ veiculos, modelos }) {
  const [filtro, setFiltro] = useState('');
  const [estado, setEstado] = useState({}); // id => salvando | ok | mensagem de erro
  const [escolhas, setEscolhas] = useState({});

  const lista = veiculos.filter((v) => !filtro
    || [v.prefixo, v.placa, v.modelo].filter(Boolean).join(' ').toLowerCase().includes(filtro.toLowerCase()));

  const vincular = (v, modeloId) => {
    setEscolhas((a) => ({ ...a, [v.id]: modeloId }));
    setEstado((a) => ({ ...a, [v.id]: 'salvando' }));
    axios.put(route('admin.frota.veiculos.modelo-3d', v.id), { modelo_3d_id: modeloId || null })
      .then(() => {
        setEstado((a) => ({ ...a, [v.id]: 'ok' }));
        router.reload({ only: ['veiculos'], preserveScroll: true });
      })
      .catch((e) => {
        setEscolhas((a) => ({ ...a, [v.id]: v.modelo_3d_id ?? '' }));
        setEstado((a) => ({ ...a, [v.id]: mensagemDeErro(e, 'Não foi possível salvar.') }));
      });
  };

  return (
    <section className="bg-white rounded-lg border">
      <div className="flex flex-wrap items-center gap-2 p-3 border-b">
        <div className="mr-auto">
          <h2 className="font-semibold text-gray-800">Modelo 3D de cada veículo</h2>
          <p className="text-xs text-gray-500">É o modelo que aparece para apontar defeitos no veículo.</p>
        </div>
        <input value={filtro} onChange={(e) => setFiltro(e.target.value)} placeholder="Buscar por prefixo, placa ou modelo"
          className="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-72" aria-label="Buscar veículo" />
      </div>
      <div className="overflow-x-auto max-h-[480px] overflow-y-auto">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-left sticky top-0">
            <tr>
              <th className="px-3 py-2">Prefixo</th>
              <th className="px-3 py-2">Placa</th>
              <th className="px-3 py-2">Modelo do veículo</th>
              <th className="px-3 py-2">Modelo 3D</th>
            </tr>
          </thead>
          <tbody className="divide-y">
            {lista.length === 0 && <tr><td colSpan={4} className="text-center text-gray-500 py-6">Nenhum veículo.</td></tr>}
            {lista.map((v) => {
              const st = estado[v.id];
              return (
                <tr key={v.id}>
                  <td className="px-3 py-2 font-medium text-gray-800">{v.prefixo ?? '—'}</td>
                  <td className="px-3 py-2 text-gray-600">{v.placa ?? '—'}</td>
                  <td className="px-3 py-2 text-gray-600">{v.modelo ?? '—'}</td>
                  <td className="px-3 py-2">
                    <div className="flex items-center gap-2">
                      <select value={escolhas[v.id] ?? v.modelo_3d_id ?? ''} onChange={(e) => vincular(v, e.target.value ? Number(e.target.value) : '')}
                        disabled={st === 'salvando'} className="border border-gray-300 rounded-lg px-2 py-1 text-sm min-w-[200px]" aria-label={`Modelo 3D do veículo ${v.prefixo ?? v.id}`}>
                        <option value="">Sem modelo 3D</option>
                        {modelos.map((m) => <option key={m.id} value={m.id}>{m.nome}</option>)}
                      </select>
                      {st === 'salvando' && <i className="fa-solid fa-spinner fa-spin text-gray-400" />}
                      {st === 'ok' && <i className="fa-solid fa-check text-green-600" />}
                      {st && st !== 'ok' && st !== 'salvando' && <span className="text-xs text-red-700">{st}</span>}
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </section>
  );
}
