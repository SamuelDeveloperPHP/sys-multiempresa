import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { emissaoCombustivel } from '../emissoes';
import AuthenticatedLayout from '@/Layouts/FleetRecordsLayout';

/**
 * Admin/Frota/Combustiveis/Index
 * CRUD dos combustíveis + fatores de emissão (referência nacional).
 * Fórmula por litro de bomba: fóssil = (1 - %bio) × fator_fossil ;
 * biogênico = %bio × fator_biogenico.
 */
export default function CombustiveisIndex({ combustiveis = [], referencias = {}, data_referencia }) {
  const [editando, setEditando] = useState(null);
  const [showForm, setShowForm] = useState(false);
  const [fuelId, setFuelId] = useState(String(combustiveis[0]?.id ?? ''));
  const [litros, setLitros] = useState('100');
  const [dataCalculo, setDataCalculo] = useState(data_referencia);
  const selecionado = combustiveis.find(c => String(c.id) === fuelId);
  const emissao = emissaoCombustivel(selecionado, litros, dataCalculo);

  const abrirNovo = () => { setEditando(null); setShowForm(true); };
  const abrirEdit = (c) => { setEditando(c); setShowForm(true); };
  const excluir = (c) => {
    if (!confirm(`Remover o combustível "${c.nome}"?`)) return;
    router.delete(route('admin.frota.combustiveis.destroy', c.id), { preserveScroll: true });
  };

  const num = (v, d = 3) => v == null ? '—' : Number(v).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });

  return (
    <AuthenticatedLayout>
      <Head title="Combustíveis e fatores de emissão" />

      <div className="p-6 w-full">
        <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-2xl font-bold">Combustíveis e fatores de emissão</h1>
            <Link href={route('admin.frota.veiculos.index')} className="text-sm text-gray-600 hover:underline">← voltar para veículos</Link>
          </div>
          <button onClick={abrirNovo} className="bg-rise-600 text-white px-3 py-1.5 rounded-lg text-sm font-medium hover:bg-rise-700">+ Novo combustível</button>
        </header>

        <div className="mb-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-lg px-4 py-3">
          <strong>CO₂ da queima do combustível:</strong> calculado pelos litros abastecidos, pelos fatores dos componentes puros e pela mistura vigente na data do abastecimento.
          CO₂ biogênico é informado separadamente. Esta estimativa não inclui CH₄, N₂O ou o ciclo de vida e não representa CO₂ equivalente.
          <p className="mt-2">Base técnica: <a href={referencias.fonte_fatores} target="_blank" rel="noreferrer" className="underline">{referencias.referencia_fatores}</a>. Misturas: {referencias.fontes_mistura?.map((url, i) => <a key={url} href={url} target="_blank" rel="noreferrer" className="underline mr-3">ANP {i + 1}</a>)}</p>
        </div>

        <section className="bg-white border rounded-lg p-5 mb-6" aria-labelledby="calculo-co2">
          <h2 id="calculo-co2" className="mb-3">Simulador de emissões por combustível</h2>
          <div className="grid md:grid-cols-3 gap-4">
            <label>Combustível<select className={inputCls} value={fuelId} onChange={e => setFuelId(e.target.value)}>{combustiveis.map(c => <option key={c.id} value={c.id}>{c.nome}</option>)}</select></label>
            <label>Volume abastecido (L)<input className={inputCls} type="number" min="0" step="0.01" value={litros} onChange={e => setLitros(e.target.value)} /></label>
            <label>Data do abastecimento<input className={inputCls} type="date" value={dataCalculo} onChange={e => setDataCalculo(e.target.value)} /></label>
          </div>
          {emissao ? <div className="mt-4 grid md:grid-cols-2 gap-4">
            <div className="bg-blue-50 p-4 rounded"><p>CO₂ fóssil estimado</p><strong className="text-2xl">{num(emissao.fossil, 3)} kg</strong><p>{num(emissao.fossil / 1000, 5)} t CO₂</p></div>
            <div className="bg-emerald-50 p-4 rounded"><p>CO₂ biogênico — informado à parte</p><strong className="text-2xl">{num(emissao.bio, 3)} kg</strong><p>Mistura biogênica: {num(emissao.fracao * 100, 0)}%</p></div>
            <p className="md:col-span-2">Fóssil = litros × (1 − fração biogênica) × fator fóssil. Biogênico = litros × fração biogênica × fator biogênico. {selecionado?.referencia_fatores || 'Fatores informados manualmente.'}</p>
          </div> : <p className="mt-4 text-amber-800">Cálculo pendente: selecione um combustível com fatores e mistura válidos para a data informada.</p>}
        </section>
        <p className="mb-3">Fatores em kg CO₂/L. Misturas abaixo consultadas em {data_referencia?.split('-').reverse().join('/')}.</p>
        <div className="bg-white rounded-lg shadow border overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 text-left">
              <tr>
                <th className="px-3 py-2">Combustível</th>
                <th className="px-3 py-2 text-right">Fator fóssil</th>
                <th className="px-3 py-2 text-right">Fator biogênico</th>
                <th className="px-3 py-2 text-right">% biogênico</th>
                <th className="px-3 py-2 text-right text-rise-700">CO₂ fóssil/L</th>
                <th className="px-3 py-2 text-right text-gray-500">CO₂ bio/L</th>
                <th className="px-3 py-2 text-center">Ativo</th>
                <th className="px-3 py-2 text-right">Ações</th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {combustiveis.length === 0 ? (
                <tr><td colSpan={8} className="text-center text-gray-500 py-6">Nenhum combustível cadastrado.</td></tr>
              ) : combustiveis.map((c) => (
                <tr key={c.id} className={`hover:bg-gray-50 ${c.ativo ? '' : 'opacity-50'}`}>
                  <td className="px-3 py-2 font-medium text-gray-800">{c.nome}<small className="block text-gray-500">{c.referencia_fatores || "Cadastro manual — fonte não informada"}</small></td>
                  <td className="px-3 py-2 text-right">{num(c.fator_fossil)}</td>
                  <td className="px-3 py-2 text-right">{num(c.fator_biogenico)}</td>
                  <td className="px-3 py-2 text-right">{num(c.perc_biogenico == null ? null : c.perc_biogenico * 100, 0)}%</td>
                  <td className="px-3 py-2 text-right font-semibold text-rise-700">{num(emissaoCombustivel(c, 1, data_referencia)?.fossil)}</td>
                  <td className="px-3 py-2 text-right text-gray-500">{num(emissaoCombustivel(c, 1, data_referencia)?.bio)}</td>
                  <td className="px-3 py-2 text-center">
                    <span className={`px-2 py-0.5 rounded text-xs ${c.ativo ? 'bg-green-100 text-green-700' : 'bg-gray-200 text-gray-600'}`}>{c.ativo ? 'Sim' : 'Não'}</span>
                  </td>
                  <td className="px-3 py-2 text-right space-x-2 whitespace-nowrap">
                    <button onClick={() => abrirEdit(c)} className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-md hover:bg-blue-100 transition">Editar</button>
                    <button onClick={() => excluir(c)} className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-700 bg-red-50 border border-red-200 rounded-md hover:bg-red-100 transition">Excluir</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {showForm && <ModalCombustivel dataReferencia={data_referencia} referencias={referencias} combustivel={editando} onClose={() => setShowForm(false)} />}
    </AuthenticatedLayout>
  );
}

const inputCls = 'w-full border border-gray-300 rounded px-3 py-2 focus:ring-2 focus:ring-rise-500 focus:border-rise-500';

function ModalCombustivel({ combustivel, onClose, referencias, dataReferencia }) {
  const editando = !!combustivel?.id;
  const { data, setData, post, put, processing, errors } = useForm({
    nome:            combustivel?.nome ?? '',
    perfil_emissao: combustivel?.perfil_emissao ?? '',
    fonte_fatores: combustivel?.fonte_fatores ?? '',
    referencia_fatores: combustivel?.referencia_fatores ?? '',
    fator_fossil:    combustivel?.fator_fossil ?? '',
    fator_biogenico: combustivel?.fator_biogenico ?? '',
    perc_biogenico:  combustivel?.perc_biogenico ?? 0,
    ativo:           combustivel?.ativo ?? true,
    ordem:           combustivel?.ordem ?? 0,
  });

  // Preview por litro de bomba (mesma fórmula do back).
  const preview = emissaoCombustivel({...data, periodos_emissao: referencias.perfis?.[data.perfil_emissao]?.periodos}, 1, dataReferencia);
  const percBio = preview?.fracao ?? (Number(data.perc_biogenico) || 0);
  const co2Fossil = preview?.fossil;
  const co2Bio = preview?.bio;
  const fmt = (v) => v == null ? 'Pendente' : v.toLocaleString('pt-BR', { minimumFractionDigits: 3, maximumFractionDigits: 3 });

  const submit = (e) => {
    e.preventDefault();
    const opts = { preserveScroll: true, onSuccess: onClose };
    if (editando) put(route('admin.frota.combustiveis.update', combustivel.id), opts);
    else post(route('admin.frota.combustiveis.store'), opts);
  };

  return (
    <div className="fixed inset-0 z-50 bg-black/50 flex items-start justify-center pt-16 px-4 overflow-y-auto" onClick={onClose}>
      <div className="bg-white rounded-lg shadow-xl w-full max-w-lg my-4" onClick={(e) => e.stopPropagation()}>
        <header className="flex items-center justify-between border-b px-6 py-4">
          <h2 className="text-lg font-bold">{editando ? `Editar: ${combustivel.nome}` : 'Novo combustível'}</h2>
          <button onClick={onClose} className="text-gray-400 hover:text-gray-700 text-xl">✕</button>
        </header>

        <form onSubmit={submit} className="p-6 space-y-4">
          <div>
            <label className="block text-sm font-semibold text-gray-700 mb-1">Nome *</label>
            <input value={data.nome} onChange={(e) => setData('nome', e.target.value)} className={inputCls} placeholder="Ex.: Diesel S10" />
            {errors.nome && <p className="text-red-600 text-xs mt-1">{errors.nome}</p>}
          </div>

          <label className="block">Regra da mistura<select className={inputCls} value={data.perfil_emissao} onChange={e => setData('perfil_emissao', e.target.value)}><option value="">Mistura manual informada abaixo</option>{Object.entries(referencias.perfis || {}).map(([key, perfil]) => <option key={key} value={key}>{perfil.label}</option>)}</select></label>
          <div className="grid grid-cols-2 gap-4">
            <div>
              <label className="block text-sm font-semibold text-gray-700 mb-1">Fator fóssil (kg CO₂/L)</label>
              <input type="number" step="0.0001" min="0" value={data.fator_fossil} onChange={(e) => setData('fator_fossil', e.target.value)} className={inputCls} />
              {errors.fator_fossil && <p className="text-red-600 text-xs mt-1">{errors.fator_fossil}</p>}
              <p className="text-[11px] text-gray-400 mt-0.5">do componente fóssil puro</p>
            </div>
            <div>
              <label className="block text-sm font-semibold text-gray-700 mb-1">Fator biogênico (kg CO₂/L)</label>
              <input type="number" step="0.0001" min="0" value={data.fator_biogenico} onChange={(e) => setData('fator_biogenico', e.target.value)} className={inputCls} />
              {errors.fator_biogenico && <p className="text-red-600 text-xs mt-1">{errors.fator_biogenico}</p>}
              <p className="text-[11px] text-gray-400 mt-0.5">do componente biogênico puro</p>
            </div>
          </div>

          <div className="grid grid-cols-2 gap-4">
            <div>
              <label className="block text-sm font-semibold text-gray-700 mb-1">% biogênico (mistura)</label>
              <div className="relative">
                <input type="number" step="1" min="0" max="100"
                  disabled={!!data.perfil_emissao} value={Math.round(percBio * 100)}
                  onChange={(e) => setData('perc_biogenico', (Number(e.target.value) || 0) / 100)}
                  className={inputCls + ' pr-8'} />
                <span className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400">%</span>
              </div>
              {errors.perc_biogenico && <p className="text-red-600 text-xs mt-1">{errors.perc_biogenico}</p>}
              <p className="text-[11px] text-gray-400 mt-0.5">ex.: diesel B15 = 15%; etanol = 100%. No perfil ANP, prevalece a mistura histórica.</p>
            </div>
            <div>
              <label className="block text-sm font-semibold text-gray-700 mb-1">Ordem</label>
              <input type="number" step="1" min="0" value={data.ordem} onChange={(e) => setData('ordem', e.target.value)} className={inputCls} />
            </div>
          </div>

          <div className="bg-gray-50 border rounded-lg px-4 py-3 flex items-center justify-around text-sm">
            <div className="text-center">
              <p className="text-[11px] uppercase text-gray-500">CO₂ fóssil/L</p>
              <p className="font-bold text-rise-700">{fmt(co2Fossil)} kg</p>
            </div>
            <div className="text-center">
              <p className="text-[11px] uppercase text-gray-500">CO₂ biogênico/L</p>
              <p className="font-bold text-gray-600">{fmt(co2Bio)} kg</p>
            </div>
          </div>

          <label className="block">Referência dos fatores<input className={inputCls} value={data.referencia_fatores} onChange={e => setData('referencia_fatores', e.target.value)} />{errors.referencia_fatores && <p>{errors.referencia_fatores}</p>}</label>
          <label className="block">Fonte (endereço https)<input className={inputCls} type="url" value={data.fonte_fatores} onChange={e => setData('fonte_fatores', e.target.value)} />{errors.fonte_fatores && <p>{errors.fonte_fatores}</p>}</label>
          <label className="flex items-center gap-2">
            <input type="checkbox" checked={data.ativo} onChange={(e) => setData('ativo', e.target.checked)} />
            <span className="text-sm">Ativo (aparece na seleção de combustível)</span>
          </label>

          <div className="flex justify-end gap-2 border-t pt-4">
            <button type="button" onClick={onClose} className="px-4 py-2 border rounded hover:bg-gray-50">Cancelar</button>
            <button type="submit" disabled={processing} className="px-6 py-2 bg-rise-600 text-white rounded hover:bg-rise-700 disabled:opacity-50">
              {processing ? 'Salvando...' : (editando ? 'Atualizar' : 'Cadastrar')}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
