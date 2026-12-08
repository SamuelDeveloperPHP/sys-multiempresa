// resources/js/offline/resumoChecklist.js
// -----------------------------------------------------------------------------
// Respostas de um checklist realizado, para as telas do app. O registro pode
// trazer as respostas como lista (aparelho e servidor) ou como texto JSON
// (cache antigo); texto quebrado não derruba a tela, vira lista vazia.
// -----------------------------------------------------------------------------

export function respostasDoChecklist(s) {
    const r = s?.respostas;
    if (Array.isArray(r)) return r;
    if (typeof r === 'string' && r.trim()) {
        try {
            const lista = JSON.parse(r);
            return Array.isArray(lista) ? lista : [];
        } catch (_) {
            return [];
        }
    }
    return [];
}

/** Contagem de conformes e não conformes; itens sem resposta ficam à parte. */
export function resumoDoChecklist(s) {
    const respostas = respostasDoChecklist(s);
    const conformes = respostas.filter((r) => r?.ok === true).length;
    const naoConformes = respostas.filter((r) => r?.ok === false).length;
    return {
        respostas,
        total: respostas.length,
        conformes,
        naoConformes,
        semResposta: respostas.length - conformes - naoConformes,
        // Não conformidade sem descrição: o servidor recusa o envio.
        semDescricao: respostas.filter((r) => r?.ok === false && !String(r?.obs || '').trim()).length,
    };
}
