// resources/js/Pages/Mobile/Veiculos/DiarioBordo/Edit.jsx
// Edição de um diário de bordo, no visual "Pátio".
//
// Diário ABERTO não mostra a leitura final: o servidor fecha o ciclo quando ela
// chega, e o fechamento tem tela própria (registra também o horário e o tempo).
import { useEffect, useState, useCallback } from 'react';
import { router, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import { toDatetimeLocalValue } from '@/utils/datetime';
import repo from '@/offline/repositories/diarioBordoRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import { patio, Campo, FaixaVeiculo, RodapeDeAcoes } from '@/Components/Mobile/Patio';

export default function DiarioBordoEdit({ veiculoId, diarioId }) {
    const parts = window.location.pathname.split('/');
    const id = veiculoId || parts[parts.indexOf('veiculos') + 1];
    const dId = diarioId || parts[parts.indexOf('diario-bordo') + 1];
    const voltar = `/mobile/veiculos/${id}/diario-bordo`;

    const [veiculo, setVeiculo] = useState(null);
    const [form, setForm] = useState(null);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => {
        (async () => {
            const v = await veiculosRepo.find(id);
            setVeiculo(v?.veiculo);
            const d = await repo.find(dId);
            if (d) {
                setForm({
                    ...d,
                    data: toDatetimeLocalValue(d.data),
                    // Registro ainda no aparelho guarda os textos com os nomes do formulário.
                    descricao: d.descricao ?? d.descricao_atividade ?? '',
                    observacao: d.observacao ?? d.observacao_fechamento ?? '',
                });
            } else setError('Registro não encontrado.');
        })();
    }, [id, dId]);

    const handleChange = (k, v) => setForm(f => ({ ...f, [k]: v }));

    const handleSave = useCallback(async () => {
        setSaving(true); setError(null);
        try {
            const payload = {
                ...form,
                km_inicial: form.km_inicial ? parseFloat(form.km_inicial) : null,
                km_final:   form.km_final   ? parseFloat(form.km_final)   : null,
                hr_inicial: form.hr_inicial ? parseFloat(form.hr_inicial) : null,
                hr_final:   form.hr_final   ? parseFloat(form.hr_final)   : null,
                // O servidor grava a observação pelo nome do fechamento.
                observacao_fechamento: form.observacao,
            };
            await repo.update(dId, payload);
            router.visit(voltar);
        } catch (e) {
            setError(e.message); setSaving(false);
        }
    }, [form, id, dId]);

    if (!form) {
        return (
            <MobileLayout header="Editar diário" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza space-y-3">
                    {error
                        ? <p className="text-[15px] font-semibold text-red-700">{error}</p>
                        : <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />}
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo?.tipo_hr == 1;
    const aberto = String(form.ciclo_status || '').toUpperCase() === 'ABERTO';

    return (
        <MobileLayout header="Editar diário" backUrl={voltar} hideBottomNav>
            <Head title="Editar diário" />

            <FaixaVeiculo veiculo={veiculo} />

            <div className="p-4 pb-16 space-y-5">
                <Campo rotulo="Data e hora" htmlFor="diario-data">
                    <input id="diario-data" type="datetime-local" value={form.data || ''}
                        onChange={(e) => handleChange('data', e.target.value)} className={patio.entrada} />
                </Campo>

                {/* Responsável é definido pelo servidor (quem abriu o diário) e
                    imutável pelo app — só o administrador ajusta, no painel web. */}
                <Campo rotulo="Responsável" htmlFor="diario-responsavel" dica="Definido por quem abriu o diário. Só o administrador altera.">
                    <input id="diario-responsavel" value={form.responsavel || ''} readOnly disabled className={patio.entrada} />
                </Campo>

                <div className={`grid ${aberto ? 'grid-cols-1' : 'grid-cols-2'} gap-3`}>
                    {isMaquina ? (
                        <>
                            <Campo rotulo="Horímetro inicial" htmlFor="diario-hr-inicial">
                                <input id="diario-hr-inicial" type="number" inputMode="decimal" step="0.1" value={form.hr_inicial || ''}
                                    onChange={(e) => handleChange('hr_inicial', e.target.value)} className={patio.entrada} />
                            </Campo>
                            {!aberto && (
                                <Campo rotulo="Horímetro final" htmlFor="diario-hr-final">
                                    <input id="diario-hr-final" type="number" inputMode="decimal" step="0.1" value={form.hr_final || ''}
                                        onChange={(e) => handleChange('hr_final', e.target.value)} className={patio.entrada} />
                                </Campo>
                            )}
                        </>
                    ) : (
                        <>
                            <Campo rotulo="KM inicial" htmlFor="diario-km-inicial">
                                <input id="diario-km-inicial" type="number" inputMode="numeric" value={form.km_inicial || ''}
                                    onChange={(e) => handleChange('km_inicial', e.target.value)} className={patio.entrada} />
                            </Campo>
                            {!aberto && (
                                <Campo rotulo="KM final" htmlFor="diario-km-final">
                                    <input id="diario-km-final" type="number" inputMode="numeric" value={form.km_final || ''}
                                        onChange={(e) => handleChange('km_final', e.target.value)} className={patio.entrada} />
                                </Campo>
                            )}
                        </>
                    )}
                </div>

                <Campo rotulo="Atividade" htmlFor="diario-descricao">
                    <textarea id="diario-descricao" rows={5} value={form.descricao}
                        onChange={(e) => handleChange('descricao', e.target.value)} className={patio.textoLongo} />
                </Campo>

                {(!aberto || form.observacao) && (
                    <Campo rotulo="Observação do fechamento" htmlFor="diario-observacao">
                        <textarea id="diario-observacao" rows={3} value={form.observacao}
                            onChange={(e) => handleChange('observacao', e.target.value)} className={patio.textoLongo} />
                    </Campo>
                )}
            </div>

            <RodapeDeAcoes erro={error}>
                <button type="button" onClick={() => router.visit(voltar)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleSave} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving ? 'Salvando…' : 'Salvar'}
                </button>
            </RodapeDeAcoes>
        </MobileLayout>
    );
}
