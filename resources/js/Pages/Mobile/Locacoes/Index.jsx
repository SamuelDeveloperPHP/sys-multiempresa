// resources/js/Pages/Mobile/Locacoes/Index.jsx
// Lista GERAL de locações (todos os veículos), no visual "Pátio". Cada locação
// é uma movimentação do veículo: origem, destino e datas.
import { Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import GlobalRecentList from '@/Components/Mobile/GlobalRecentList';
import LinhaMovimentacao from '@/Components/Mobile/LinhaMovimentacao';
import repo from '@/offline/repositories/locacoesRepo';
import { ordenarMovimentacoes } from '@/offline/movimentacoes';

// locacoesRepo não tem listAllRecent: lê tudo do aparelho e ordena aqui.
const repoDaLista = {
    ...repo,
    listAllRecent: async () => ordenarMovimentacoes(await repo.listAll()),
};

export default function LocacoesGlobalIndex() {
    return (
        <MobileLayout header="Locações">
            <Head title="Locações" />
            <GlobalRecentList
                variant="patio"
                title="Locações"
                icon="fa-route"
                repo={repoDaLista}
                detailHrefBuilder={(l, v) => `/mobile/veiculos/${v?.id || l.veiculo_id}/locacoes`}
                renderItem={(l, v, href) => (
                    <LinhaMovimentacao l={l} href={href} prefixo={v ? (v.placa || v.prefixo) : `Veículo #${l.veiculo_id}`} />
                )}
                emptyLabel="Nenhuma locação registrada."
            />
        </MobileLayout>
    );
}
