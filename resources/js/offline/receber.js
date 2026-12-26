// resources/js/offline/receber.js
import db from './db';
import { idEmTexto, semEnvioAberto } from './conflitos';

/**
 * Troca a cópia local pelos registros que vieram do servidor, menos os que têm
 * envio em aberto: a edição do motorista não some da tela, e a versão que ele
 * viu continua sendo a base da comparação no servidor.
 */
export async function receberDoServidor(nome, linhas, doEscopo = () => true) {
    const tabela = db.table(nome);
    await db.transaction('rw', tabela, db.sync_queue, async () => {
        const itens = await db.sync_queue
            .filter((q) => q.table === nome && q.server_id != null && (q.status !== 'completed' || q.sw_processed === true))
            .toArray();
        const naFila = new Set(itens.map((q) => String(q.server_id)));
        // Id em texto: cópia que versões antigas do app criavam ao editar (ver idEmTexto).
        await tabela.filter((r) => (r._sync_status === 'synced' || idEmTexto(r.id)) && doEscopo(r) && !naFila.has(String(r.id))).delete();
        await tabela.bulkPut(semEnvioAberto(linhas, naFila));
    });
    return linhas.length;
}
