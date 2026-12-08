// resources/js/Pages/Mobile/Veiculos/ChecklistFrota/Servicos/Show.jsx
// Checklist realizado, no visual "Pátio": quantos itens conformes e não
// conformes, cada resposta com a descrição e a foto, e a observação geral.
import { useContext, useEffect, useState } from 'react';
import { router, Link, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import { formatWallClock } from '@/utils/datetime';
import FotoEvidencia from '@/Components/Mobile/FotoEvidencia';
import { alertDialog } from '@/utils/dialogs';
import repo from '@/offline/repositories/checklistsRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { patio, Aviso, FaixaVeiculo, RodapeDeAcoes, Destaque, LinhaDeDetalhe } from '@/Components/Mobile/Patio';
import { resumoDoChecklist } from '@/offline/resumoChecklist';

const br = (n) => Number(n || 0).toLocaleString('pt-BR');

export default function ChecklistServicoShow({ veiculoId, servicoId }) {
    const parts = window.location.pathname.split('/');
    const id = veiculoId || parts[parts.indexOf('veiculos') + 1];
    const sId = servicoId || parts[parts.indexOf('servicos') + 1];
    const voltar = `/mobile/veiculos/${id}/checklist`;

    const grants = useContext(GrantedModules);
    const podeEditar = allows(grants, 'frota.checklist-execucoes', 'edit');
    const podeExcluir = allows(grants, 'frota.checklist-execucoes', 'delete');
    const [s, setS] = useState(null);
    const [veiculo, setVeiculo] = useState(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);

    useEffect(() => { (async () => { setS(await repo.findServico(sId)); })(); }, [sId]);

    useEffect(() => {
        veiculosRepo.find(id).then((v) => setVeiculo(v?.veiculo || null)).catch(() => {});
    }, [id]);

    const handleDelete = async () => {
        setDeleting(true);
        try {
            await repo.removeServico(sId);
            router.visit(voltar);
        } catch (e) {
            await alertDialog({ title: 'Erro ao excluir', text: e.message, icon: 'error' });
            setDeleting(false);
        }
    };

    if (!s) {
        return (
            <MobileLayout header="Checklist" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                </div>
            </MobileLayout>
        );
    }

    const r = resumoDoChecklist(s);
    const enviado = !s._sync_status || s._sync_status === 'synced';

    return (
        <MobileLayout header="Checklist" backUrl={voltar} hideBottomNav>
            <Head title="Checklist" />

            <FaixaVeiculo veiculo={veiculo}>
                <div>
                    <p className="font-patio-cond text-[26px] font-bold uppercase leading-none">{s.template_nome || 'Checklist'}</p>
                    <p className="text-[14px] text-patio-claro mt-1.5">{s.data ? formatWallClock(s.data).replace(',', '').slice(0, 16) : '—'}</p>
                </div>
                <div className="grid grid-cols-2 gap-2.5">
                    <Destaque rotulo="Conformes" valor={`${r.conformes} de ${r.total}`} />
                    <Destaque rotulo="Não conformes" valor={r.naoConformes} amarelo={r.naoConformes > 0} />
                </div>
            </FaixaVeiculo>

            <div className="p-4 space-y-3">
                {!enviado && <Aviso tipo="pendente">Ainda não foi enviado ao servidor.</Aviso>}

                {(s.responsavel || s.km_atual != null || s.hr_atual != null) && (
                    <section className={`${patio.cartao} divide-y-2 divide-patio-painel`}>
                        {s.responsavel && <LinhaDeDetalhe rotulo="Responsável" valor={s.responsavel} />}
                        {s.km_atual != null && <LinhaDeDetalhe rotulo="KM" valor={`${br(s.km_atual)} km`} />}
                        {s.hr_atual != null && <LinhaDeDetalhe rotulo="Horímetro" valor={`${br(s.hr_atual)} h`} />}
                    </section>
                )}

                <ul className="space-y-2.5">
                    {r.respostas.map((resp, i) => {
                        const naoConforme = resp.ok === false;
                        return (
                            <li key={resp.item_id ?? i} className={`bg-white border-2 ${naoConforme ? 'border-red-700' : 'border-patio-ink'} rounded-lg p-3`}>
                                <div className="flex items-start gap-2.5">
                                    <span
                                        className={`w-8 h-8 flex-shrink-0 rounded-md flex items-center justify-center ${
                                            resp.ok === true ? 'bg-patio-ink text-patio-amarelo' : naoConforme ? 'bg-red-700 text-white' : 'bg-patio-painel text-patio-cinza'
                                        }`}
                                    >
                                        <i className={`fa-solid ${resp.ok === true ? 'fa-check' : naoConforme ? 'fa-xmark' : 'fa-minus'}`} aria-hidden="true" />
                                        <span className="sr-only">{resp.ok === true ? 'Conforme' : naoConforme ? 'Não conforme' : 'Sem resposta'}</span>
                                    </span>
                                    <div className="flex-1 min-w-0 space-y-1">
                                        <p className="text-[16px] font-semibold leading-snug">{resp.item_nome}</p>
                                        {resp.obs && <p className={`text-[15px] ${naoConforme ? 'text-red-800' : 'text-[#45453F]'}`}>{resp.obs}</p>}
                                        {/* Foto: local (base64, pendente) ou do servidor (foto_url) */}
                                        <FotoEvidencia src={resp.foto_data_url || resp.foto_url} alt={`Foto do item ${resp.item_nome || i + 1}`} />
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>

                {s.observacao_geral && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Observação geral</p>
                        <p className="text-[16px] whitespace-pre-line">{s.observacao_geral}</p>
                    </section>
                )}
            </div>

            {(podeEditar || podeExcluir) && <RodapeDeAcoes>
                {podeEditar && (
                    <Link href={`${voltar}/servicos/${sId}/editar`} className={`${patio.botaoSecundario} flex-1`}>
                        <i className="fa-solid fa-pen" aria-hidden="true" /> Editar
                    </Link>
                )}
                {!podeExcluir ? null : !confirmDelete ? (
                    <button type="button" onClick={() => setConfirmDelete(true)} className={`${patio.botaoPerigo} flex-1`}>
                        <i className="fa-solid fa-trash" aria-hidden="true" /> Excluir
                    </button>
                ) : (
                    <button
                        type="button"
                        onClick={handleDelete}
                        disabled={deleting}
                        className="flex-1 flex items-center justify-center gap-2 h-14 px-4 rounded-md border-2 border-red-700 bg-red-700 text-white font-patio-cond text-[20px] font-bold uppercase tracking-wide disabled:opacity-60"
                    >
                        {deleting ? 'Excluindo…' : 'Confirmar exclusão'}
                    </button>
                )}
            </RodapeDeAcoes>}
        </MobileLayout>
    );
}
