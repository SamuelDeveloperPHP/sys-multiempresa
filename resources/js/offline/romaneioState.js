export function confirmedReceipt(record, local) {
    return record?.receipt || (local?._sync_status === 'synced' && local.recebido_em ? local : null);
}
export function effectivePhase(record, local, actions) {
    if (!record?.current) return record?.status;
    const observed = Date.parse(record.as_of || 0);
    const candidates = [...actions.filter(a => a.version_id === record.id && a._sync_status === 'synced'), ...(local?._sync_status === 'synced' ? [local] : [])]
        .filter(a => a.server_status && (record.revision != null
            ? Number(a.server_revision) > Number(record.revision)
            : Date.parse(a.confirmed_at || a.recebido_em || 0) > observed))
        .sort((a,b) => record.revision != null ? Number(a.server_revision) - Number(b.server_revision) : Date.parse(a.confirmed_at || a.recebido_em) - Date.parse(b.confirmed_at || b.recebido_em));
    return candidates.at(-1)?.server_status || record.status;
}
