import { useLiveQuery } from 'dexie-react-hooks';
import db from '@/offline/db';
export default function RomaneioInboxLink() {
    const pending = useLiveQuery(async () => {
        const rows = await db.romaneios.toArray();
        const receipts = await db.romaneio_recebimentos.toArray();
        return rows.filter(row => row.current && row.status === 'disponibilizado' && !row.receipt && !receipts.some(r => r.version_id === row.id && r._sync_status === 'synced')).length;
    }, [], 0);
    return <a href="/mobile/romaneios" className="block border rounded-lg bg-white px-4 py-3 font-semibold text-[#1554be]">Meus romaneios {pending > 0 && <span className="ml-2 rounded-full bg-amber-100 px-2 py-1 text-amber-900">{pending} aguardando recebimento</span>}</a>;
}
