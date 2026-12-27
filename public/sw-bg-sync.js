// public/sw-bg-sync.js
// -----------------------------------------------------------------------------
// Background Sync (arquitetura.md §7) — BÔNUS Android/Chrome.
//
// Anexado ao Service Worker gerado pelo VitePWA via workbox.importScripts.
// Quando o app registra a etiqueta configurada no cliente (syncQueue.js), o browser
// dispara o evento 'sync' assim que houver conectividade — MESMO com o app
// fechado — e este handler reenvia a fila de mutações pendentes.
//
// REGRAS (agent.md #5): nunca dependa disto. iOS/Safari não suporta SyncManager
// e este arquivo simplesmente nunca é acionado lá — o envio manual com o app
// aberto continua sendo o caminho principal em todas as plataformas.
//
// SEGURANÇA DO REPLAY: os creates carregam client_uuid e o servidor deduplica;
// updates são PUT idempotentes e levam a versão
// que o motorista viu (_base), que o servidor confere; DELETE 404 = já apagado. Portanto, mesmo que o
// app e este handler enviem o mesmo item (corrida), não há duplicação.
//
// RECONCILIAÇÃO: este handler NÃO mexe nas tabelas de dados locais (a lógica
// de onSyncSuccess vive no bundle do app). Ele marca o item da fila com
// sw_processed=true + server_data; na próxima abertura do app,
// syncQueue.reconcileSwResults() aplica o resultado aos registros locais.
// -----------------------------------------------------------------------------

/* eslint-disable no-restricted-globals */

const BACKGROUND_SYNC_TAG = 'sga-sync-pendentes';
const OFFLINE_DB_NAME = 'sys_multiempresa_offline';
const QUEUE_STORE = 'sync_queue';
const API_BASE = '/api/mobile';
const MAX_ITEMS_PER_SYNC = 30; // orçamento de execução do evento é limitado

self.addEventListener('sync', (event) => {
    const scope = event.tag.slice(BACKGROUND_SYNC_TAG.length + 1);
    if (event.tag.startsWith(BACKGROUND_SYNC_TAG + ':') && /^[1-9]\d*:[1-9]\d*(?::[1-9]\d*)?$/.test(scope)) {
        event.waitUntil(processPendingQueue(scope));
    }
});

// Abre o IndexedDB SEM versão (não cria/upgrada — se o app nunca rodou aqui,
// não há o que sincronizar).
function openOfflineDb(scope = null) {
    return new Promise((resolve, reject) => {
        const req = indexedDB.open(scope ? OFFLINE_DB_NAME + '_' + scope : OFFLINE_DB_NAME);
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
        req.onupgradeneeded = () => {
            // DB não existia — aborta a criação vazia.
            req.transaction.abort();
            reject(new Error('DB local inexistente'));
        };
    });
}

self.mobileSessionScope = async function () {
    let auth;
    try {
        auth = await openOfflineDb();
        const session = await new Promise((resolve, reject) => {
            const req = auth.transaction('meta').objectStore('meta').get('offline_session');
            req.onsuccess = () => resolve(req.result?.value);
            req.onerror = () => reject(req.error);
        });
        if (session?.user_id && session.company_id && Date.parse(session.expires_at) > Date.now()) {
            return session.user_id + ':' + session.company_id + (session.branch_id ? ':' + session.branch_id : '');
        }
    } catch { /* Sem sessão válida, não reutilizar dados autenticados. */ }
    finally { auth?.close(); }
    return null;
};

function getQueuedItems(db) {
    return new Promise((resolve, reject) => {
        const tx = db.transaction(QUEUE_STORE, 'readonly');
        const req = tx.objectStore(QUEUE_STORE).getAll();
        req.onsuccess = () => resolve(req.result || []);
        req.onerror = () => reject(req.error);
    });
}

// Grava o resultado do envio, a menos que o motorista tenha mexido no item
// enquanto ele viajava: nesse caso vale o que está na fila. Se foi uma nova
// edição, a base passa a ser o registro que o servidor acabou de devolver.
function putQueuedItem(db, item, lidoEm) {
    return new Promise((resolve, reject) => {
        const tx = db.transaction(QUEUE_STORE, 'readwrite');
        const store = tx.objectStore(QUEUE_STORE);
        const req = store.get(item.id);
        req.onsuccess = () => {
            const atual = req.result;
            if (!atual) return;
            if (atual.updated_at === lidoEm) {
                store.put(item);
            } else if (item.status === 'completed' && atual.op === 'update' && atual.payload?._base && item.server_data?.id) {
                store.put({ ...atual, payload: { ...atual.payload, _base: item.server_data } });
            }
        };
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error);
    });
}

// CSRF: o grupo de middleware 'web' exige token. O SW não tem document.cookie,
// mas o Cookie Store API existe em todo browser que suporta Background Sync
// (Chrome/Edge/Android). Laravel aceita o valor do cookie XSRF-TOKEN no header
// X-XSRF-TOKEN (mesmo mecanismo do axios).
async function readCsrfToken() {
    try {
        if (!self.cookieStore) return null;
        const c = await self.cookieStore.get('XSRF-TOKEN');
        return c?.value ? decodeURIComponent(c.value) : null;
    } catch (_) {
        return null;
    }
}

async function processPendingQueue(scope) {
    let db;
    try {
        db = await openOfflineDb(scope);
    } catch (_) {
        return; // sem DB local — nada a fazer
    }

    try {
        const todos = await getQueuedItems(db);
        const pendentes = todos
            .filter((i) => i && (i.status === 'pending' || i.status === 'failed'))
            .sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)))
            .slice(0, MAX_ITEMS_PER_SYNC);

        if (!pendentes.length) return;

        const xsrf = await readCsrfToken();
        if (!xsrf) return; // sem CSRF não há como enviar — o app envia depois

        const METODO = { create: 'POST', update: 'PUT', delete: 'DELETE' };
        let houveTransitorio = false;

        // A foto espera o defeito dela: só vai depois que ele entrou no servidor.
        const semServidor = new Set(todos.filter((i) => i && i.op === 'create' && i.status !== 'completed').map((i) => i.local_id));

        for (const item of pendentes) {
            if (item.depende_de && semServidor.has(item.depende_de)) continue;
            if (await self.mobileSessionScope() !== scope) return;
            const metodo = METODO[item.op];
            if (!metodo || !item.endpoint) continue;

            let resp;
            try {
                resp = await fetch(API_BASE + item.endpoint, {
                    method: metodo,
                    credentials: 'include',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': xsrf,
                        'X-Mobile-Context': scope,
                    },
                    body: JSON.stringify(item.payload || {}),
                });
            } catch (_) {
                // Rede caiu no meio do sync — marca failed e sinaliza retry
                houveTransitorio = true;
                await putQueuedItem(db, {
                    ...item,
                    status: 'failed',
                    attempts: (item.attempts || 0) + 1,
                    last_error: 'Falha de rede durante Background Sync',
                    updated_at: new Date().toISOString(),
                }, item.updated_at);
                continue;
            }

            if (resp.ok || (metodo === 'DELETE' && resp.status === 404)) {
                let serverData = null;
                try {
                    const j = await resp.json();
                    serverData = j?.data ?? j?.record ?? j ?? null;
                } catch (_) { /* corpo vazio (ex.: DELETE) */ }
                semServidor.delete(item.local_id);
                await putQueuedItem(db, {
                    ...item,
                    status: 'completed',
                    sw_processed: true,     // reconciliado pelo app na próxima abertura
                    server_data: serverData,
                    last_error: null,
                    updated_at: new Date().toISOString(),
                }, item.updated_at);
            } else if (resp.status === 409) {
                const j = await resp.json().catch(() => null);
                if (j?.code !== 'conflito') return; // trocou de usuário ou de empresa
                // O registro mudou no servidor: o motorista decide na próxima abertura do app.
                await putQueuedItem(db, {
                    ...item,
                    status: 'conflict',
                    sw_processed: true,
                    conflito: j.data,
                    last_error: j.message,
                    updated_at: new Date().toISOString(),
                }, item.updated_at);
            } else if (resp.status === 401 || resp.status === 419) {
                // Sessão expirou: nada mais vai passar — para tudo, sem retry.
                return;
            } else if (resp.status >= 500 || resp.status === 408 || resp.status === 429) {
                houveTransitorio = true;
                await putQueuedItem(db, {
                    ...item,
                    status: 'failed',
                    attempts: (item.attempts || 0) + 1,
                    last_error: `HTTP ${resp.status} no Background Sync`,
                    updated_at: new Date().toISOString(),
                }, item.updated_at);
            } else {
                // 4xx permanente — mesma semântica do syncQueue do app
                let msg = `HTTP ${resp.status}`;
                try {
                    const j = await resp.json();
                    if (j?.message) msg = j.message;
                } catch (_) { /* sem corpo */ }
                await putQueuedItem(db, {
                    ...item,
                    status: 'rejected',
                    sw_processed: true,     // app aplica markRecordRejected depois
                    attempts: (item.attempts || 0) + 1,
                    last_error: msg,
                    updated_at: new Date().toISOString(),
                }, item.updated_at);
            }
        }

        // Rejeitar a promise faz o browser reagendar o sync (backoff nativo).
        if (houveTransitorio) {
            throw new Error('Itens transitórios pendentes — reagendar sync');
        }
    } finally {
        try { db.close(); } catch (_) { /* ignore */ }
    }
}
