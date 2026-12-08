// resources/js/Pages/Mobile/Veiculos/Abastecimento/Index.jsx
// Abastecimentos de um veículo guardados no aparelho, no visual "Pátio".
import { useContext, useEffect, useState, useCallback } from 'react';
import { Link, Head } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/abastecimentosRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import ClearCacheButton from '@/Components/Mobile/ClearCacheButton';
import { patio, FaixaVeiculo } from '@/Components/Mobile/Patio';
import LinhaAbastecimento from '@/Components/Mobile/LinhaAbastecimento';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';

export default function AbastecimentoIndex({ veiculoId }) {
    const id = veiculoId || window.location.pathname.split('/').reverse()[1];
    const { online } = useOnlineStatus();
    const podeCriar = allows(useContext(GrantedModules), 'frota.abastecimentos', 'create');
    const [veiculo, setVeiculo] = useState(null);
    const [syncing, setSyncing] = useState(false);

    // Lista REATIVA (Dexie liveQuery): re-renderiza sozinha quando o sync ou
    // o limpar cache mexem no banco local — o selo "Não enviado" some na hora.
    const items = useLiveQuery(() => repo.listByVeiculo(id), [id]);
    const loading = items === undefined;

    const syncNow = useCallback(async () => {
        if (!online) return;
        setSyncing(true);
        try { await repo.syncByVeiculo(id); }
        catch (err) { /* mantém cache */ }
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

    return (
        <MobileLayout header="Abastecimentos" backUrl={`/mobile/veiculos/${id}`}>
            <Head title="Abastecimentos" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    {loading ? 'Carregando…' : `${total} ${total === 1 ? 'abastecimento guardado' : 'abastecimentos guardados'} no aparelho`}
                    {syncing && <i className="fa-solid fa-rotate fa-spin ml-2 text-xs" aria-label="Atualizando" />}
                </p>
            </FaixaVeiculo>

            <div className="p-4 space-y-3">
                {podeCriar && (
                    <Link href={`/mobile/veiculos/${id}/abastecimentos/criar`} className={`${patio.botaoPrincipal} w-full h-16 text-[22px]`}>
                        <i className="fa-solid fa-gas-pump" aria-hidden="true" /> Novo abastecimento
                    </Link>
                )}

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
                        <i className="fa-solid fa-gas-pump text-4xl" aria-hidden="true" />
                        <p className="text-[16px]">Nenhum abastecimento deste veículo no aparelho.</p>
                    </div>
                ) : (
                    <ul className="space-y-2.5">
                        {items.map((a) => (
                            <li key={a.id || a._local_id}>
                                <LinhaAbastecimento a={a} href={`/mobile/veiculos/${id}/abastecimentos/${a.id || a._local_id}`} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </MobileLayout>
    );
}
