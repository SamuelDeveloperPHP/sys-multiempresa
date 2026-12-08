// resources/js/Pages/Mobile/Checklists/Index.jsx
// Lista GLOBAL de checklists realizados (todos os veículos), no visual "Pátio".
import { Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import GlobalRecentList from '@/Components/Mobile/GlobalRecentList';
import LinhaChecklist from '@/Components/Mobile/LinhaChecklist';
import repo from '@/offline/repositories/checklistsRepo';

export default function ChecklistsGlobalIndex() {
    return (
        <MobileLayout header="Checklists">
            <Head title="Checklists" />
            <GlobalRecentList
                variant="patio"
                title="Checklists realizados"
                icon="fa-clipboard-check"
                repo={repo}
                detailHrefBuilder={(s, v) => v
                    ? `/mobile/veiculos/${v.id}/checklist/servicos/${s.id || s._local_id}`
                    : `/mobile/veiculos/${s.veiculo_id || s.id_veiculo}/checklist/servicos/${s.id || s._local_id}`}
                renderItem={(s, v, href) => (
                    <LinhaChecklist
                        s={s}
                        href={href}
                        prefixo={v ? (v.placa || v.prefixo) : `Veículo #${s.veiculo_id || s.id_veiculo}`}
                    />
                )}
                emptyLabel="Nenhum checklist realizado no aparelho."
            />
        </MobileLayout>
    );
}
