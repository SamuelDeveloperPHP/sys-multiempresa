import db, { activeScope, getMeta, setMeta } from '../db';
import apiClient from '../api/client';
import { getNetworkStatus } from '../hooks/useOnlineStatus';
import { allows, permissionKey, requireLocalAction } from '../modulePermissions';
import { registerBackgroundSync } from '../syncQueue';

export async function downloadRomaneios() {
    if (!allows(await getMeta(permissionKey), 'frota.romaneios-recebimentos', 'list')) return 0;
    const status = getNetworkStatus();
    if (status.forcedOffline || !status.navigatorOnline) throw new Error('Conecte-se para atualizar os romaneios.');
    const scope = activeScope, records = [];
    let page = 1, lastPage;
    do {
        const { data, headers } = await apiClient.get('/romaneios', { params: { page } });
        if (scope !== activeScope || headers['x-mobile-context'] !== scope) throw new Error('Usuário ou empresa mudou durante a atualização.');
        records.push(...data.data); lastPage = data.last_page; page++;
    } while (page <= lastPage);
    await db.transaction('rw', db.romaneios, async () => {
        // Não apagar recibos/ações pendentes ao substituir o catálogo.
        await db.romaneios.clear();
        await db.romaneios.bulkPut(records);
    });
    await setMeta('romaneios_updated_at', new Date().toISOString());
    return records.length;
}

export async function queueRomaneioAction(version, action, motivo = '') {
    const receipt = action === 'receber';
    const table = receipt ? 'romaneio_recebimentos' : 'romaneio_acoes';
    await requireLocalAction(table, receipt ? 'create' : action === 'visualizar' ? 'view' : 'edit');
    const uuid = crypto.randomUUID(), created_at = new Date().toISOString();
    const endpoint = `/romaneios/${version.id}/` + (receipt ? 'receber' : action === 'visualizar' ? 'visualizar' : `acoes/${action}`);
    const payload = { client_uuid: uuid, version_id: version.id, hash: version.hash, acknowledged: receipt, motivo };
    await db.transaction('rw', db.table(table), db.sync_queue, async () => {
        const previous = await db.table(table).where('version_id').equals(version.id).toArray();
        if (previous.some(row => row.acao === action && ['pending_create', 'pending_update'].includes(row._sync_status))) {
            throw new Error('Esta ação já está pendente de envio. Use “Enviar dados” para sincronizar.');
        }
        await db.table(table).add({ id: uuid, _local_id: uuid, client_uuid: uuid, version_id: version.id, acao: action, created_at, _sync_status: 'pending_create' });
        await db.sync_queue.add({ table, op: 'create', payload, endpoint, local_id: uuid, server_id: null, attempts: 0, last_error: null, status: 'pending', created_at, updated_at: created_at });
    });
    registerBackgroundSync();
    return uuid;
}
