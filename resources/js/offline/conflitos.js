// resources/js/offline/conflitos.js
// -----------------------------------------------------------------------------
// Conflito de edição: o registro mudou no servidor entre o app baixá-lo e a
// alteração do motorista chegar lá. O app manda `_base` (o registro como o
// tinha recebido) e quem compara é o servidor (ConferenciaDeEdicao.php).
// Aqui ficam só as funções puras; a fila está em syncQueue.js.
// -----------------------------------------------------------------------------

/** Registro como veio do servidor, sem os campos de controle do aparelho. */
export function baseDoRegistro(registro) {
    if (!registro || registro._sync_status !== 'synced') return null;
    return Object.fromEntries(Object.entries(registro).filter(([k]) => !k.startsWith('_')));
}

/**
 * Junta uma nova edição à que já espera na fila. A base continua sendo a da
 * primeira edição (ou nenhuma, se o item veio de uma versão antiga do app).
 */
export function juntarEdicao(anterior, nova) {
    const { _resolvido, ...resto } = anterior || {};
    return { ...resto, ...nova };
}

/**
 * Id de registro do servidor que virou texto. A tela recebe o id pela URL ("12")
 * e o IndexedDB separa "12" de 12: gravar pela chave em texto cria uma cópia.
 */
export function idEmTexto(id) {
    return typeof id === 'string' && /^\d+$/.test(id);
}

/** Situações de um item de fila que ainda não chegou ao servidor. */
export const EM_ABERTO = ['pending', 'failed', 'rejected', 'conflict'];

export function ehConflito(status, corpo) {
    return status === 409 && corpo?.code === 'conflito' && Array.isArray(corpo?.data?.campos);
}

/** Campos que dependem um do outro (quantidade, preço e total) viram uma escolha só. */
export function gruposDoConflito(conflito) {
    const grupos = new Map();
    for (const campo of conflito?.campos || []) {
        if (!grupos.has(campo.grupo)) grupos.set(campo.grupo, []);
        grupos.get(campo.grupo).push(campo);
    }
    return [...grupos].map(([grupo, campos]) => ({ grupo, campos }));
}

/**
 * Envio refeito com a decisão do motorista. `escolhas`: { [grupo]: 'meu' | 'servidor' }.
 * O que ficou do servidor sai do envio; a base passa a ser o registro que o
 * motorista acabou de ver, então uma terceira mudança volta a aparecer.
 */
export function aplicarEscolhas(payload, conflito, escolhas) {
    const novo = { ...payload, _base: conflito.registro, _resolvido: true };
    for (const { grupo, campos } of gruposDoConflito(conflito)) {
        if (escolhas[grupo] !== 'servidor') continue;
        for (const campo of campos) {
            for (const chave of campo.chaves || []) delete novo[chave];
            if (campo.tipo === 'resposta' && Array.isArray(novo.respostas)) {
                const id = Number(campo.campo.split('.')[1]);
                const doServidor = (conflito.registro.respostas || []).find((r) => Number(r.item_id) === id);
                if (doServidor) novo.respostas = novo.respostas.map((r) => (Number(r.item_id) === id ? doServidor : r));
            }
        }
    }
    return novo;
}

/** Linhas do servidor que podem substituir as do aparelho: nunca as que têm envio em aberto. */
export function semEnvioAberto(linhas, naFila) {
    return linhas.filter((r) => !naFila.has(String(r.id)));
}

const br = (n, casas = 2) => Number(n).toLocaleString('pt-BR', { maximumFractionDigits: casas });

export function valorLegivel(campo, valor) {
    if (campo.tipo === 'foto') return valor ? 'Foto atual' : 'Sem foto';
    if (campo.tipo === 'resposta') {
        return [valor?.ok ? 'Conforme' : 'Não conforme', valor?.obs, valor?.foto ? 'com foto' : null].filter(Boolean).join(', ');
    }
    if (valor === null || valor === undefined || valor === '') return 'Em branco';
    if (campo.tipo === 'dinheiro') return Number(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 4 }).replace(/\u00a0/g, ' ');
    if (campo.tipo === 'numero') return br(valor);
    if (campo.tipo === 'data') {
        // Data de negócio: lê os dígitos, sem converter fuso (ver utils/datetime.js).
        const m = String(valor).match(/(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2})/);
        return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}` : String(valor);
    }
    if (campo.tipo === 'situacao') return String(valor).toUpperCase() === 'ABERTO' ? 'Aberto' : 'Fechado';
    return String(valor);
}
