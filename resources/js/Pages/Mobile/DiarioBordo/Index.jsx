// resources/js/Pages/Mobile/DiarioBordo/Index.jsx
// Lista GLOBAL (cross-veículo) de registros do diário de bordo, no visual "Pátio".
import { Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import GlobalRecentList from '@/Components/Mobile/GlobalRecentList';
import LinhaDiario from '@/Components/Mobile/LinhaDiario';
import repo from '@/offline/repositories/diarioBordoRepo';

export default function DiarioBordoGlobalIndex() {
    return (
        <MobileLayout header="Diário de bordo">
            <Head title="Diário de bordo" />
            <GlobalRecentList
                variant="patio"
                title="Diário de bordo"
                icon="fa-book"
                repo={repo}
                detailHrefBuilder={(d, v) => v
                    ? `/mobile/veiculos/${v.id}/diario-bordo/${d.id || d._local_id}`
                    : `/mobile/veiculos/${d.veiculo_id || d.id_veiculo}/diario-bordo/${d.id || d._local_id}`}
                renderItem={(d, v, href) => (
                    <LinhaDiario
                        d={d}
                        href={href}
                        prefixo={v ? (v.placa || v.prefixo) : `Veículo #${d.veiculo_id || d.id_veiculo}`}
                    />
                )}
                emptyLabel="Nenhum diário no aparelho."
            />
        </MobileLayout>
    );
}
