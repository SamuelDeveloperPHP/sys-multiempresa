// resources/js/Pages/Mobile/Veiculos/Locacoes/Index.jsx
// Locações de um veículo (movimentações: origem, destino e datas), no visual
// "Pátio". Só leitura: o cadastro é no painel.
import { useCallback, useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import repo from '@/offline/repositories/locacoesRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import { Aviso, botao, FaixaVeiculo } from '@/Components/Mobile/Patio';
import LinhaMovimentacao from '@/Components/Mobile/LinhaMovimentacao';
import { ordenarMovimentacoes } from '@/offline/movimentacoes';

export default function LocacoesIndex({ veiculoId }) {
    const id = veiculoId || window.location.pathname.split('/').reverse()[1];
    const { online } = useOnlineStatus();
    const [veiculo, setVeiculo] = useState(null);
    const [syncing, setSyncing] = useState(false);
    const [erro, setErro] = useState(null);

    // Lista reativa: atualiza sozinha quando o download grava no aparelho.
    const items = useLiveQuery(async () => ordenarMovimentacoes(await repo.listByVeiculo(id)), [id]);
    const loading = items === undefined;

    const syncNow = useCallback(async () => {
        if (!online) return;
        setSyncing(true);
        setErro(null);
        try { await repo.syncByVeiculo(id); }
        catch { setErro('Não foi possível atualizar agora. Mostrando o que está no aparelho.'); }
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
        <MobileLayout header="Locações" backUrl={`/mobile/veiculos/${id}`}>
            <Head title="Locações" />

            <FaixaVeiculo veiculo={veiculo}>
                <p className="text-[14px] text-patio-claro">
                    {loading ? 'Carregando…' : `${total} ${total === 1 ? 'locação' : 'locações'} no aparelho`}
                    {syncing && <i className="fa-solid fa-rotate fa-spin ml-2 text-xs" aria-label="Atualizando" />}
                </p>
            </FaixaVeiculo>

            <div className="p-4 space-y-3">
                {online ? (
                    <button type="button" onClick={syncNow} disabled={syncing} className={`${botao('secundario', 'compacto')} w-full`}>
                        <i className={`fa-solid fa-rotate ${syncing ? 'fa-spin' : ''}`} aria-hidden="true" /> Atualizar
                    </button>
                ) : (
                    <Aviso tipo="info">Sem rede: mostrando as locações guardadas no aparelho.</Aviso>
                )}
                {erro && <Aviso tipo="atencao">{erro}</Aviso>}

                {loading ? (
                    <div className="text-center py-12 text-patio-cinza">
                        <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                    </div>
                ) : total === 0 ? (
                    <div className="text-center py-12 text-patio-cinza space-y-2">
                        <i className="fa-solid fa-route text-4xl" aria-hidden="true" />
                        <p className="text-[16px]">Nenhuma locação deste veículo no aparelho.</p>
                    </div>
                ) : (
                    <ul className="space-y-2.5">
                        {items.map((l) => <li key={l.id}><LinhaMovimentacao l={l} /></li>)}
                    </ul>
                )}
            </div>
        </MobileLayout>
    );
}
