// resources/js/Pages/Mobile/Veiculos/ChecklistFrota/Index.jsx
// -----------------------------------------------------------------------------
// Checklist do veículo, no visual "Pátio": os modelos disponíveis (um cartão
// grande para começar cada um) e os últimos checklists guardados no aparelho.
// -----------------------------------------------------------------------------
import { useContext, useEffect, useState, useCallback } from 'react';
import { Link, Head } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/checklistsRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import ClearCacheButton from '@/Components/Mobile/ClearCacheButton';
import { patio, botao, FaixaVeiculo } from '@/Components/Mobile/Patio';
import LinhaChecklist from '@/Components/Mobile/LinhaChecklist';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';

export default function ChecklistFrotaIndex({ veiculoId }) {
    const id = veiculoId || window.location.pathname.split('/').reverse()[1];
    const { online } = useOnlineStatus();
    const podeRegistrar = allows(useContext(GrantedModules), 'frota.checklist-execucoes', 'create');
    const [veiculo, setVeiculo] = useState(null);
    const [syncing, setSyncing] = useState(false);

    // Listas REATIVAS (Dexie liveQuery): refletem sync/limpeza na hora —
    // o selo "Não enviado" some assim que o envio conclui.
    const templates = useLiveQuery(() => repo.listChecklists(id), [id]);
    const historico = useLiveQuery(() => repo.listServicosByVeiculo(id), [id]);
    const loading = templates === undefined || historico === undefined;

    const syncNow = useCallback(async () => {
        if (!online) return;
        setSyncing(true);
        try {
            await repo.syncChecklists(id);                 // sync POR VEÍCULO
            await repo.syncServicosByVeiculo(id);
        } catch (e) { /* cache */ }
        finally { setSyncing(false); }
    }, [online, id]);

    useEffect(() => {
        (async () => {
            const v = await veiculosRepo.find(id);
            setVeiculo(v?.veiculo);
            if (online) await syncNow();
        })();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [id]);

    const total = (historico || []).length;

    return (
        <MobileLayout header="Checklist" backUrl={`/mobile/veiculos/${id}`}>
            <Head title="Checklist do veículo" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    {loading ? 'Carregando…' : `${total} ${total === 1 ? 'checklist guardado' : 'checklists guardados'} no aparelho`}
                    {syncing && <i className="fa-solid fa-rotate fa-spin ml-2 text-xs" aria-label="Atualizando" />}
                </p>
            </FaixaVeiculo>

            <div className="p-4 space-y-5">
                {/* Modelos disponíveis: cada um é o atalho para começar */}
                {podeRegistrar && (
                    <section className="space-y-2.5">
                        <h2 className={patio.rotulo}>Fazer checklist</h2>
                        {loading ? (
                            <div className="text-center py-6 text-patio-cinza">
                                <i className="fa-solid fa-spinner fa-spin text-2xl" aria-hidden="true" />
                            </div>
                        ) : templates.length === 0 ? (
                            <div className={`${patio.cartao} p-4 text-center space-y-2`}>
                                <p className="text-[15px] text-[#45453F]">Nenhum modelo de checklist para este veículo no aparelho.</p>
                                {online
                                    ? <p className="text-[13px] text-patio-cinza">Toque em Atualizar para buscar no servidor.</p>
                                    : <p className="text-[13px] font-semibold text-red-700">Conecte-se à internet para buscar os modelos.</p>}
                            </div>
                        ) : (
                            <ul className="space-y-2.5">
                                {templates.map((t) => (
                                    <li key={t.id}>
                                        <Link
                                            href={`/mobile/veiculos/${id}/checklist/iniciar/${t.id}`}
                                            className="min-h-[76px] flex items-center gap-3.5 bg-white border-2 border-patio-ink rounded-lg px-3.5 py-3 active:bg-patio-amarelo"
                                        >
                                            <span className="w-12 h-12 flex-shrink-0 rounded-md bg-patio-ink text-patio-amarelo flex items-center justify-center">
                                                <i className="fa-solid fa-clipboard-check text-[22px]" aria-hidden="true" />
                                            </span>
                                            <span className="flex-1 min-w-0">
                                                <span className="block font-patio-cond text-[22px] font-bold uppercase leading-none">
                                                    {t.nome || t.titulo || `Checklist #${t.id}`}
                                                </span>
                                                <span className="block text-[14px] text-patio-cinza leading-snug mt-1 line-clamp-2">
                                                    {t.descricao || 'Toque para começar'}
                                                </span>
                                            </span>
                                            <i className="fa-solid fa-chevron-right" aria-hidden="true" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                <div className="flex gap-2">
                    {online && (
                        <button type="button" onClick={syncNow} disabled={syncing} className={`${botao('secundario', 'compacto')} flex-1`}>
                            <i className={`fa-solid fa-rotate ${syncing ? 'fa-spin' : ''}`} aria-hidden="true" /> Atualizar
                        </button>
                    )}
                    {/* Limpa SÓ o cache deste módulo (listas reativas — atualizam sozinhas) */}
                    <ClearCacheButton
                        clearFn={() => repo.clearSyncedByVeiculo(id)}
                        className={`${botao('perigo', 'compacto')} flex-1`}
                    />
                </div>

                {/* Últimos checklists deste veículo */}
                <section className="space-y-2.5">
                    <div className="flex items-center justify-between gap-3">
                        <h2 className={patio.rotulo}>Últimos checklists</h2>
                        {total > 0 && (
                            <Link href="/mobile/checklists" className="text-[15px] font-bold underline underline-offset-2">
                                Ver todos
                            </Link>
                        )}
                    </div>
                    {loading ? null : total === 0 ? (
                        <div className="text-center py-8 text-patio-cinza space-y-2">
                            <i className="fa-solid fa-clipboard-list text-4xl" aria-hidden="true" />
                            <p className="text-[16px]">Nenhum checklist deste veículo no aparelho.</p>
                        </div>
                    ) : (
                        <ul className="space-y-2.5">
                            {historico.slice(0, 5).map((s) => (
                                <li key={s.id || s._local_id}>
                                    <LinhaChecklist s={s} href={`/mobile/veiculos/${id}/checklist/servicos/${s.id || s._local_id}`} />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </MobileLayout>
    );
}
