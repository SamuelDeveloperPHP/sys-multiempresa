// resources/js/Pages/Mobile/Veiculos/DiarioBordo/Index.jsx
// Diários de bordo de um veículo guardados no aparelho, no visual "Pátio".
// Com um diário seu aberto neste veículo, a ação principal é fechá-lo.
import { useContext, useEffect, useState, useCallback } from 'react';
import { Link, Head, usePage } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/diarioBordoRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import useOpenCycles from '@/offline/hooks/useOpenCycles';
import ClearCacheButton from '@/Components/Mobile/ClearCacheButton';
import { patio, FaixaVeiculo } from '@/Components/Mobile/Patio';
import LinhaDiario from '@/Components/Mobile/LinhaDiario';
import { diaEHora } from '@/Components/Mobile/LinhaAbastecimento';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';

export default function DiarioBordoIndex({ veiculoId }) {
    const id = veiculoId || window.location.pathname.split('/').reverse()[1];
    const { online } = useOnlineStatus();
    const { auth } = usePage().props;
    const grants = useContext(GrantedModules);
    const podeAbrir = allows(grants, 'frota.diario', 'create');
    const podeFechar = allows(grants, 'frota.diario', 'edit');
    const { openDiario } = useOpenCycles(auth?.user?.id);
    const [veiculo, setVeiculo] = useState(null);
    const [syncing, setSyncing] = useState(false);

    // Lista REATIVA (Dexie liveQuery): reflete sync/limpeza na hora.
    const items = useLiveQuery(() => repo.listByVeiculo(id), [id]);
    const loading = items === undefined;

    const syncNow = useCallback(async () => {
        if (!online) return;
        setSyncing(true);
        try { await repo.syncByVeiculo(id); }
        catch (e) { /* cache */ }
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

    const total = (items || []).length;
    const abertoAqui = openDiario && Number(openDiario.veiculo_id) === Number(id) ? openDiario : null;
    const aberturaAqui = diaEHora(abertoAqui?.horario_inicial || abertoAqui?.data);
    const base = `/mobile/veiculos/${id}/diario-bordo`;

    return (
        // A faixa global de "diário aberto" repetiria o aviso desta tela quando o aberto é deste veículo.
        <MobileLayout header="Diário de bordo" backUrl={`/mobile/veiculos/${id}`} hideCyclesBanner={!!abertoAqui}>
            <Head title="Diário de bordo" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    {loading ? 'Carregando…' : `${total} ${total === 1 ? 'registro guardado' : 'registros guardados'} no aparelho`}
                    {syncing && <i className="fa-solid fa-rotate fa-spin ml-2 text-xs" aria-label="Atualizando" />}
                </p>
            </FaixaVeiculo>

            <div className="p-4 space-y-3">
                {abertoAqui && podeFechar ? (
                    <Link
                        href={`${base}/${abertoAqui.id}/close`}
                        className="flex flex-col items-center justify-center w-full min-h-[64px] px-4 py-2 rounded-md border-2 border-patio-ink bg-patio-amarelo text-patio-ink active:translate-y-px"
                    >
                        <span className="flex items-center gap-2 font-patio-cond text-[22px] font-bold uppercase tracking-wide">
                            <i className="fa-solid fa-flag-checkered" aria-hidden="true" /> Fechar diário
                        </span>
                        <span className="text-[13px] font-semibold">Aberto desde {aberturaAqui.hora} de {aberturaAqui.dia}</span>
                    </Link>
                ) : abertoAqui ? (
                    // Sem permissão de fechar: explica por que não há "Abrir diário".
                    <Link href={`${base}/${abertoAqui.id}`} className="flex items-center gap-3 bg-patio-amarelo border-2 border-patio-ink rounded-lg px-3.5 py-3">
                        <span className="w-3 h-3 rounded-full bg-patio-ink flex-shrink-0" aria-hidden="true" />
                        <span className="flex-1 text-[15px] font-semibold leading-snug">
                            Seu diário está aberto desde {aberturaAqui.hora} de {aberturaAqui.dia}. Seu usuário não pode fechá-lo pelo app.
                        </span>
                        <i className="fa-solid fa-chevron-right" aria-hidden="true" />
                    </Link>
                ) : podeAbrir ? (
                    <Link href={`${base}/criar`} className={`${patio.botaoPrincipal} w-full h-16 text-[22px]`}>
                        <i className="fa-solid fa-play" aria-hidden="true" /> Abrir diário
                    </Link>
                ) : null}

                <div className="flex gap-2">
                    {online && (
                        <button type="button" onClick={syncNow} disabled={syncing} className={`${patio.botaoSecundario} flex-1 h-12 text-[17px]`}>
                            <i className={`fa-solid fa-rotate ${syncing ? 'fa-spin' : ''}`} aria-hidden="true" /> Atualizar
                        </button>
                    )}
                    {/* Limpa SÓ o cache deste módulo (lista é reativa — atualiza sozinha) */}
                    <ClearCacheButton
                        clearFn={() => repo.clearSyncedByVeiculo(id)}
                        className={`${patio.botaoPerigo} flex-1 h-12 text-[17px]`}
                    />
                </div>

                {loading ? (
                    <div className="text-center py-12 text-patio-cinza">
                        <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                    </div>
                ) : items.length === 0 ? (
                    <div className="text-center py-12 text-patio-cinza space-y-2">
                        <i className="fa-solid fa-book text-4xl" aria-hidden="true" />
                        <p className="text-[16px]">Nenhum diário deste veículo no aparelho.</p>
                    </div>
                ) : (
                    <ul className="space-y-2.5">
                        {items.map((d) => (
                            <li key={d.id || d._local_id}>
                                <LinhaDiario d={d} href={`${base}/${d.id || d._local_id}`} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </MobileLayout>
    );
}
