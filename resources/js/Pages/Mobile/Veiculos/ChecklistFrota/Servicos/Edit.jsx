// resources/js/Pages/Mobile/Veiculos/ChecklistFrota/Servicos/Edit.jsx
// -----------------------------------------------------------------------------
// Edição de checklist realizado, no visual "Pátio": revisar respostas e a
// observação geral. Item não conforme exige descrição, como no registro — o
// servidor recusa o envio sem ela.
// -----------------------------------------------------------------------------
import { useEffect, useState, useCallback } from 'react';
import { router, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/checklistsRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import ItemDoChecklist from '@/Components/Mobile/ItemDoChecklist';
import { patio, Campo, FaixaVeiculo, RodapeDeAcoes } from '@/Components/Mobile/Patio';
import { respostasDoChecklist } from '@/offline/resumoChecklist';

export default function ChecklistServicoEdit({ veiculoId, servicoId }) {
    const parts = window.location.pathname.split('/');
    const id = veiculoId || parts[parts.indexOf('veiculos') + 1];
    const sId = servicoId || parts[parts.indexOf('servicos') + 1];
    const detalhe = `/mobile/veiculos/${id}/checklist/servicos/${sId}`;

    const [s, setS] = useState(null);
    const [veiculo, setVeiculo] = useState(null);
    const [respostas, setRespostas] = useState([]);
    const [observacaoGeral, setObservacaoGeral] = useState('');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => {
        (async () => {
            const rec = await repo.findServico(sId);
            if (!rec) { setError('Registro não encontrado.'); return; }
            setS(rec);
            setRespostas(respostasDoChecklist(rec));
            setObservacaoGeral(rec.observacao_geral || '');
        })();
    }, [sId]);

    useEffect(() => {
        veiculosRepo.find(id).then((v) => setVeiculo(v?.veiculo || null)).catch(() => {});
    }, [id]);

    const setResposta = (idx, key, value) => {
        setRespostas(rs => rs.map((r, i) => i === idx ? { ...r, [key]: value } : r));
    };

    const handleSave = useCallback(async () => {
        const semObs = respostas.filter((r) => r.ok === false && !String(r.obs || '').trim());
        if (semObs.length) {
            const nomes = semObs.map((r) => r.item_nome).filter(Boolean).slice(0, 3).join(', ');
            setError(`Descreva a não conformidade de: ${nomes}${semObs.length > 3 ? '…' : ''}`);
            return;
        }
        setSaving(true); setError(null);
        try {
            await repo.updateServico(sId, {
                respostas,
                observacao_geral: observacaoGeral,
            });
            router.visit(detalhe);
        } catch (e) {
            setError(e.message); setSaving(false);
        }
    }, [respostas, observacaoGeral, sId, id]);

    if (!s) {
        return (
            <MobileLayout header="Editar checklist" backUrl={detalhe} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    {error
                        ? <p className="text-[15px] font-semibold text-red-700">{error}</p>
                        : <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />}
                </div>
            </MobileLayout>
        );
    }

    return (
        <MobileLayout header="Editar checklist" backUrl={detalhe} hideBottomNav>
            <Head title="Editar checklist" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="font-patio-cond text-[24px] font-bold uppercase leading-none">{s.template_nome || 'Checklist'}</p>
            </FaixaVeiculo>

            <div className="p-4 pb-16 space-y-3">
                {respostas.map((r, i) => (
                    <ItemDoChecklist
                        key={r.item_id ?? i}
                        numero={i + 1}
                        nome={r.item_nome}
                        resposta={r}
                        onResponder={(ok) => setResposta(i, 'ok', ok)}
                        onDescrever={(texto) => setResposta(i, 'obs', texto)}
                    />
                ))}

                <Campo rotulo="Observação geral" htmlFor="checklist-observacao">
                    <textarea
                        id="checklist-observacao"
                        rows={3}
                        value={observacaoGeral}
                        onChange={(e) => setObservacaoGeral(e.target.value)}
                        className={patio.textoLongo}
                    />
                </Campo>
            </div>

            <RodapeDeAcoes erro={error}>
                <button type="button" onClick={() => router.visit(detalhe)} className={`${patio.botaoSecundario} flex-1`}>
                    Cancelar
                </button>
                <button type="button" onClick={handleSave} disabled={saving} className={`${patio.botaoPrincipal} flex-[2]`}>
                    {saving ? 'Salvando…' : 'Salvar'}
                </button>
            </RodapeDeAcoes>
        </MobileLayout>
    );
}
