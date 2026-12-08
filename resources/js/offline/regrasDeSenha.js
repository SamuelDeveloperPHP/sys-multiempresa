// resources/js/offline/regrasDeSenha.js
// -----------------------------------------------------------------------------
// Regras da nova senha no app (Perfil > Alterar senha). Seguem as do servidor
// (MobileApiController::changePassword: mínimo 8, letras e números, fora de
// vazamentos), mais a de não ter sequência numérica. O servidor é quem decide;
// aqui é só para avisar antes de enviar. Testado em tests/Frontend/regras-de-senha.test.mjs.
// -----------------------------------------------------------------------------

const temLetra = (s) => /\p{L}/u.test(s);
const temNumero = (s) => /\d/.test(s);
const temMaiuscula = (s) => /\p{Lu}/u.test(s);
const temMinuscula = (s) => /\p{Ll}/u.test(s);
const temSimbolo = (s) => /[^\p{L}\d\s]/u.test(s);

/** 4 ou mais dígitos seguidos em ordem (1234, 9876). */
export function temSequenciaNumerica(s, minimo = 4) {
    let sobe = 1, desce = 1;
    for (let i = 1; i < s.length; i++) {
        const a = s[i - 1], b = s[i];
        if (/\d/.test(a) && /\d/.test(b)) {
            const d = Number(b) - Number(a);
            sobe = d === 1 ? sobe + 1 : 1;
            desce = d === -1 ? desce + 1 : 1;
            if (sobe >= minimo || desce >= minimo) return true;
        } else {
            sobe = 1; desce = 1;
        }
    }
    return false;
}

/** Força de 0 a 4, para a barrinha. Sequência numérica nunca passa de 1. */
export function forcaDaSenha(s) {
    if (!s) return 0;
    const pontos = [s.length >= 8, temMaiuscula(s), temMinuscula(s), temNumero(s), temSimbolo(s)].filter(Boolean).length;
    return temSequenciaNumerica(s) ? Math.min(pontos, 1) : Math.min(pontos, 4);
}

/** Cada regra da nova senha e se ela já foi cumprida. */
export function regrasDaNovaSenha(s) {
    return [
        { texto: 'Pelo menos 8 caracteres', ok: s.length >= 8 },
        { texto: 'Letras e números', ok: temLetra(s) && temNumero(s) },
        { texto: 'Sem sequência numérica (1234, 9876)', ok: s.length > 0 && !temSequenciaNumerica(s) },
    ];
}

/**
 * Erro de cada campo antes de enviar; objeto vazio quando está tudo certo.
 * Chaves: atual, nova, confirmacao.
 */
export function errosDaTroca({ atual, nova, confirmacao }) {
    const erros = {};
    if (!atual) erros.atual = 'Digite a senha que você usa hoje.';
    if (!nova) erros.nova = 'Digite a nova senha.';
    else if (nova.length < 8) erros.nova = 'A nova senha precisa ter pelo menos 8 caracteres.';
    else if (!temLetra(nova) || !temNumero(nova)) erros.nova = 'Use letras e números na nova senha.';
    else if (temSequenciaNumerica(nova)) erros.nova = 'Evite sequências numéricas, como 1234 ou 9876.';
    if (!confirmacao) erros.confirmacao = 'Repita a nova senha.';
    else if (nova && confirmacao !== nova) erros.confirmacao = 'As duas senhas não são iguais.';
    return erros;
}
