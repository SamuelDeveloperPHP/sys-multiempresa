// resources/js/Pages/Mobile/Abastecimentos/Index.jsx
// Lista GLOBAL (cross-veículo) de abastecimentos recentes, no visual "Pátio".
import { Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import GlobalRecentList from '@/Components/Mobile/GlobalRecentList';
import LinhaAbastecimento from '@/Components/Mobile/LinhaAbastecimento';
import repo from '@/offline/repositories/abastecimentosRepo';

export default function AbastecimentosGlobalIndex() {
    return (
        <MobileLayout header="Abastecimentos">
            <Head title="Abastecimentos" />
            <GlobalRecentList
                variant="patio"
                title="Abastecimentos recentes"
                icon="fa-gas-pump"
                repo={repo}
                detailHrefBuilder={(a, v) => v
                    ? `/mobile/veiculos/${v.id}/abastecimentos/${a.id || a._local_id}`
                    : `/mobile/veiculos/${a.veiculo_id}/abastecimentos/${a.id || a._local_id}`}
                renderItem={(a, v, href) => (
                    <LinhaAbastecimento a={a} href={href} prefixo={v ? (v.placa || v.prefixo) : `Veículo #${a.veiculo_id}`} />
                )}
                emptyLabel="Nenhum abastecimento registrado."
            />
        </MobileLayout>
    );
}
