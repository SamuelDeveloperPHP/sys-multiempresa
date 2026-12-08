// resources/js/Pages/Mobile/Veiculos/Abastecimento/Edit.jsx
// Edição de um abastecimento guardado no aparelho, no visual "Pátio".
import { useEffect, useState, useCallback } from 'react';
import { router, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import { toDatetimeLocalValue } from '@/utils/datetime';
import repo from '@/offline/repositories/abastecimentosRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import { patio, Campo, Opcoes, Aviso, FaixaVeiculo, RodapeDeAcoes } from '@/Components/Mobile/Patio';

const COMBUSTIVEIS = ['Diesel S10', 'Diesel S500', 'Gasolina', 'Etanol', 'GNV', 'Arla 32'];

export default function AbastecimentoEdit({ veiculoId, abastecimentoId }) {
    const parts = window.location.pathname.split('/');
    const id = veiculoId || parts[parts.indexOf('veiculos') + 1];
    const aId = abastecimentoId || parts[parts.indexOf('abastecimentos') + 1];

    const [veiculo, setVeiculo] = useState(null);
    const [form, setForm] = useState(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => {
        (async () => {
            const v = await veiculosRepo.find(id);
            setVeiculo(v?.veiculo);
            const a = await repo.find(aId);
            if (a) {
                setForm({
                    ...a,
                    data: toDatetimeLocalValue(a.data),
                });
            } else {
                setError('Registro não encontrado no cache local.');
            }
        })();
    }, [id, aId]);

    const handleChange = (field, value) => {
        setForm((f) => {
            const next = { ...f, [field]: value };
            if (field === 'quantidade' || field === 'valor_do_litro') {
                const q = parseFloat(next.quantidade) || 0;
                const vv = parseFloat(next.valor_do_litro) || 0;
                if (q && vv) next.valor_total = (q * vv).toFixed(2);
            }
            return next;
        });
    };

    const handleSave = useCallback(async () => {
        setSaving(true); setError(null);
        try {
            const payload = {
                data: form.data,
                fornecedor: form.fornecedor,
                combustivel: form.combustivel,
                quantidade: parseFloat(form.quantidade) || 0,
                valor_do_litro: parseFloat(form.valor_do_litro) || 0,
                valor_total: parseFloat(form.valor_total) || 0,
                km_atual: form.km_atual ? parseFloat(form.km_atual) : null,
                hr_atual: form.hr_atual ? parseFloat(form.hr_atual) : null,
                observacao: form.observacao,
            };
            await repo.update(aId, payload);
            router.visit(`/mobile/veiculos/${id}/abastecimentos`);
        } catch (e) {
            setError(e.message);
            setSaving(false);
        }
    }, [form, aId, id]);

    const voltar = `/mobile/veiculos/${id}/abastecimentos`;

    if (!form) {
        return (
            <MobileLayout header="Editar abastecimento" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza space-y-3">
                    {error
                        ? <Aviso tipo="erro">{error}</Aviso>
                        : <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />}
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo?.tipo_hr == 1;
    // Combustível lançado com outro nome (ex.: pelo painel) continua escolhível.
    const opcoesCombustivel = !form.combustivel || COMBUSTIVEIS.includes(form.combustivel)
        ? COMBUSTIVEIS
        : [...COMBUSTIVEIS, form.combustivel];

    return (
        <MobileLayout header="Editar abastecimento" backUrl={voltar} hideBottomNav>
            <Head title="Editar abastecimento" />
            <FaixaVeiculo veiculo={veiculo} />

            <div className="p-4 pb-16 space-y-5">
                <Campo rotulo="Data e hora" htmlFor="edicao-data">
                    <input id="edicao-data" type="datetime-local" value={form.data || ''}
                        onChange={(e) => handleChange('data', e.target.value)} className={patio.entrada} />
                </Campo>

                {isMaquina ? (
                    <Campo rotulo="Horímetro atual" htmlFor="edicao-hr">
                        <input id="edicao-hr" type="number" inputMode="decimal" step="0.1" value={form.hr_atual || ''}
                            onChange={(e) => handleChange('hr_atual', e.target.value)} className={patio.entrada} />
                    </Campo>
                ) : (
                    <Campo rotulo="KM atual" htmlFor="edicao-km">
                        <input id="edicao-km" type="number" inputMode="numeric" value={form.km_atual || ''}
                            onChange={(e) => handleChange('km_atual', e.target.value)} className={patio.entrada} />
                    </Campo>
                )}

                <Campo rotulo="Posto / fornecedor" htmlFor="edicao-fornecedor">
                    <input id="edicao-fornecedor" value={form.fornecedor || ''} autoComplete="off"
                        onChange={(e) => handleChange('fornecedor', e.target.value)} className={patio.entrada} />
                </Campo>

                <Opcoes
                    rotulo="Combustível"
                    opcoes={opcoesCombustivel}
                    valor={form.combustivel || ''}
                    onChange={(c) => handleChange('combustivel', c)}
                />

                <div className="grid grid-cols-2 gap-3">
                    <Campo rotulo="Litros" htmlFor="edicao-litros">
                        <input id="edicao-litros" type="number" inputMode="decimal" step="0.01" value={form.quantidade || ''}
                            onChange={(e) => handleChange('quantidade', e.target.value)} className={patio.entrada} />
                    </Campo>
                    <Campo rotulo="Preço do litro (R$)" htmlFor="edicao-preco">
                        <input id="edicao-preco" type="number" inputMode="decimal" step="0.001" value={form.valor_do_litro || ''}
                            onChange={(e) => handleChange('valor_do_litro', e.target.value)} className={patio.entrada} />
                    </Campo>
                </div>

                <Campo rotulo="Total (R$)" htmlFor="edicao-total" dica="Recalculado ao mudar litros ou preço do litro.">
                    <input id="edicao-total" type="number" inputMode="decimal" step="0.01" value={form.valor_total || ''}
                        onChange={(e) => handleChange('valor_total', e.target.value)} className={patio.entrada} />
                </Campo>

                <Campo rotulo="Observação" htmlFor="edicao-observacao">
                    <textarea id="edicao-observacao" rows={3} value={form.observacao || ''} placeholder="Opcional"
                        onChange={(e) => handleChange('observacao', e.target.value)} className={patio.textoLongo} />
                </Campo>
            </div>

            <RodapeDeAcoes erro={error}>
                <button type="button" onClick={() => router.visit(voltar)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleSave} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving
                        ? <><i className="fa-solid fa-spinner fa-spin" aria-hidden="true" /> Salvando…</>
                        : <><i className="fa-solid fa-check" aria-hidden="true" /> Salvar</>}
                </button>
            </RodapeDeAcoes>
        </MobileLayout>
    );
}
