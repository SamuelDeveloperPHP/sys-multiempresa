import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { emissaoCombustivel, dataHoraLocal } from '../emissoes';
import AuthenticatedLayout from '@/Layouts/FleetRecordsLayout';

export default function AbastecimentoForm({ abastecimento, veiculos, obras, funcionarios, combustiveis = [] }) {
  const editando = !!abastecimento?.id;

  const { data, setData, post, put, processing, errors } = useForm({
    veiculo_id: abastecimento?.veiculo_id ?? '',
    id_obra: abastecimento?.id_obra ?? '',
    id_funcionario: abastecimento?.id_funcionario ?? '',
    data_abastecimento: abastecimento?.data_abastecimento?.replace(' ', 'T').substring(0, 16) ?? dataHoraLocal(),
    km_anterior: abastecimento?.km_anterior ?? '',
    km_atual: abastecimento?.km_atual ?? '',
    hr_anterior: abastecimento?.hr_anterior ?? '',
    hr_atual: abastecimento?.hr_atual ?? '',
    fornecedor: abastecimento?.fornecedor ?? '',
    combustivel: abastecimento?.combustivel ?? '',
    id_combustivel: abastecimento?.id_combustivel ?? '',
    tipo: abastecimento?.tipo ?? '',
    quantidade: abastecimento?.quantidade ?? '',
    valor_do_litro: abastecimento?.valor_do_litro ?? '',
    valor_total: abastecimento?.valor_total ?? '',
    arquivo_app: abastecimento?.arquivo_app ?? '',
  });

  const selecionado = combustiveis.find(c => String(c.id) === String(data.id_combustivel));
  const emissao = emissaoCombustivel(selecionado, data.quantidade, data.data_abastecimento);
  // Total = quantidade * valor_do_litro (auto)
  useEffect(() => {
    const q = parseFloat(data.quantidade) || 0;
    const v = parseFloat(data.valor_do_litro) || 0;
    setData('valor_total', (q * v).toFixed(2));
  }, [data.quantidade, data.valor_do_litro]);

  const submit = (e) => {
    e.preventDefault();
    editando ? put(route('admin.frota.abastecimentos.update', abastecimento.id))
             : post(route('admin.frota.abastecimentos.store'));
  };

  return (
    <AuthenticatedLayout>
      <Head title={editando ? 'Editar abastecimento' : 'Novo abastecimento'} />
      <div className="p-6 max-w-3xl mx-auto">
        <header className="mb-6">
          <h1 className="text-2xl font-bold">{editando ? 'Editar abastecimento' : 'Novo abastecimento'}</h1>
          <Link href={route('admin.frota.abastecimentos.index')} className="text-sm text-gray-600 hover:underline">← voltar</Link>
        </header>

        <form onSubmit={submit} className="bg-white rounded-lg shadow border p-6">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="mb-3">
              <label className="block text-sm font-semibold mb-1">Veículo *</label>
              <select value={data.veiculo_id} onChange={e => { const v = veiculos.find(v => String(v.id) === e.target.value); const c = combustiveis.find(c => String(c.id) === String(v?.id_combustivel_padrao)); setData(d => ({...d, veiculo_id: e.target.value, id_combustivel: c?.id ?? '', combustivel: c?.nome ?? ''})); }}
                      className="w-full border border-gray-300 rounded px-3 py-2">
                <option value="">— selecione —</option>
                {veiculos.map((v) => (
                  <option key={v.id} value={v.id}>{v.prefixo} {v.placa ? `(${v.placa})` : ''}</option>
                ))}
              </select>
              {errors.veiculo_id && <p className="text-red-600 text-sm mt-1">{errors.veiculo_id}</p>}
            </div>

            <div className="mb-3">
              <label className="block text-sm font-semibold mb-1">Filial</label>
              <select value={data.id_obra} onChange={(e) => setData('id_obra', e.target.value)}
                      className="w-full border border-gray-300 rounded px-3 py-2">
                <option value="">—</option>
                {obras.map((o) => <option key={o.id} value={o.id}>{o.nome_fantasia}</option>)}
              </select>
            </div>

            <div className="mb-3">
              <label className="block text-sm font-semibold mb-1">Funcionário (motorista)</label>
              <select value={data.id_funcionario} onChange={(e) => setData('id_funcionario', e.target.value)}
                      className="w-full border border-gray-300 rounded px-3 py-2">
                <option value="">—</option>
                {funcionarios.map((f) => <option key={f.id} value={f.id}>{f.nome}</option>)}
              </select>
            </div>

            <AbastecimentoField data={data} setData={setData} errors={errors} label="Data e hora *" name="data_abastecimento" type="datetime-local" />

            <AbastecimentoField data={data} setData={setData} errors={errors} label="Fornecedor" name="fornecedor" />
            <div><label htmlFor="combustivel-ref" className="block text-sm font-semibold mb-1">Combustível abastecido</label><select id="combustivel-ref" className="w-full border rounded px-3 py-2" value={data.id_combustivel} onChange={e => { const c = combustiveis.find(c => String(c.id) === e.target.value); setData(d => ({...d, id_combustivel: e.target.value, combustivel: c?.nome ?? ''})); }}><option value="">— selecione —</option>{combustiveis.map(c => <option key={c.id} value={c.id}>{c.nome}</option>)}</select>{errors.id_combustivel && <p>{errors.id_combustivel}</p>}</div>
            <AbastecimentoField data={data} setData={setData} errors={errors} label="Tipo" name="tipo" />
            <AbastecimentoField data={data} setData={setData} errors={errors} label="Quantidade (L) *" name="quantidade" type="number" step="0.01" min="0" />
            <AbastecimentoField data={data} setData={setData} errors={errors} label="Valor por litro (R$) *" name="valor_do_litro" type="number" step="0.0001" min="0" />
            <div className="mb-3">
              <label className="block text-sm font-semibold mb-1">Total (R$)</label>
              <input value={data.valor_total} readOnly
                     className="w-full border border-gray-300 rounded px-3 py-2 bg-gray-100 font-bold" />
            </div>

            <AbastecimentoField data={data} setData={setData} errors={errors} label="Km anterior" name="km_anterior" type="number" min="0" />
            <AbastecimentoField data={data} setData={setData} errors={errors} label="Km atual" name="km_atual" type="number" min="0" />
            <AbastecimentoField data={data} setData={setData} errors={errors} label="Horímetro anterior" name="hr_anterior" type="number" min="0" />
            <AbastecimentoField data={data} setData={setData} errors={errors} label="Horímetro atual" name="hr_atual" type="number" min="0" />
          </div>

          <p className="my-4 bg-blue-50 p-4 rounded">{emissao ? `Emissão estimada: ${emissao.fossil.toLocaleString('pt-BR', {maximumFractionDigits: 3})} kg CO₂ fóssil + ${emissao.bio.toLocaleString('pt-BR', {maximumFractionDigits: 3})} kg biogênico (informado à parte).` : 'Emissão pendente: informe combustível, fatores e data válidos.'}</p>
          <div className="mt-6 flex gap-2 justify-end">
            <Link href={route('admin.frota.abastecimentos.index')} className="px-4 py-2 border rounded hover:bg-gray-50">Cancelar</Link>
            <button type="submit" disabled={processing}
                    className="px-4 py-2 bg-rise-600 text-white rounded hover:bg-rise-700 disabled:opacity-50">
              {processing ? 'Salvando...' : (editando ? 'Atualizar' : 'Cadastrar')}
            </button>
          </div>
        </form>
      </div>
    </AuthenticatedLayout>
  );
}

function AbastecimentoField({ label, name, type = 'text', step, min, data, setData, errors }) {
  return <div className="mb-3">
    <label htmlFor={`ab-${name}`} className="block text-sm font-semibold mb-1">{label}</label>
    <input id={`ab-${name}`} type={type} step={step} min={min} value={data[name]}
      onChange={e => setData(name, e.target.value)} className="w-full border border-gray-300 rounded px-3 py-2" />
    {errors[name] && <p className="text-red-600 text-sm mt-1">{errors[name]}</p>}
  </div>;
}
