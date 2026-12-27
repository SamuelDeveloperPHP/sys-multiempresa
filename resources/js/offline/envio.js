// Regras puras do envio da fila (testadas em tests/Frontend/envio.test.mjs).

const PADRAO = 15000;
const MAXIMO = 180000;
const BYTES_POR_SEGUNDO = 15000; // 3G ruim: cerca de 120 kbps

/** Tempo limite do envio, em ms: o padrão para dados comuns e mais para quem leva foto. */
export function tempoLimite(payload) {
    const bytes = payload ? JSON.stringify(payload).length : 0;
    return Math.min(MAXIMO, PADRAO + Math.round((bytes / BYTES_POR_SEGUNDO) * 1000));
}

/** `anteriores`: itens da fila com o registro de que este depende. Sem nenhum, ele já entrou e saiu da fila. */
export function precisaEsperar(anteriores) {
    return anteriores.some((i) => i.op === 'create' && i.status !== 'completed');
}
