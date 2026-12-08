// resources/js/Components/Mobile/lerPlacaOuPrefixo.js
// -----------------------------------------------------------------------------
// Lê, no texto que o OCR devolveu, a placa do veículo (antiga ABC-1234 ou
// Mercosul ABC1D23) ou o prefixo interno da frota (AC-001).
//
// A placa vem primeiro: o padrão do prefixo também casaria com o começo de uma
// placa ("ABC123" de "ABC1234") e devolveria um prefixo que não existe.
// -----------------------------------------------------------------------------

// Confusões clássicas de OCR em posições que só podem ser número.
const DIGIT_FIX = {
    O: '0', Q: '0', D: '0', I: '1', L: '1', '|': '1',
    Z: '2', S: '5', G: '6', T: '7', B: '8',
};

export const PREFIXO_PADRAO = /[A-Z]{2,3}\s*-?\s*\d{3}/i;
const PLACA = /([A-Z]{3})\s*-?\s*(\d[A-Z0-9]\d{2})(?![A-Z0-9])/;
const PLACA_TOLERANTE = /([A-Z]{3})\s*-?\s*([A-Z0-9|]{4})(?![A-Z0-9])/;
const PREFIXO_TOLERANTE = /([A-Z]{2,3})\s*-?\s*([A-Z0-9|]{3})/;

const digitos = (s) => s.split('').map((c) => DIGIT_FIX[c] ?? c).join('');

export function extrairPlacaOuPrefixo(texto, { prefixRegex = PREFIXO_PADRAO, maxLength = 7 } = {}) {
    if (!texto) return null;
    const up = String(texto).toUpperCase().replace(/[–—]/g, '-');

    const placa = up.match(PLACA);
    if (placa) return placa[1] + placa[2];

    const estrito = up.match(prefixRegex);
    if (estrito) {
        const limpo = estrito[0].replace(/\s+/g, '').replace('-', '');
        return prefixo(limpo.replace(/[0-9]/g, ''), limpo.replace(/[^0-9]/g, ''), maxLength);
    }

    const placaTolerante = up.match(PLACA_TOLERANTE);
    if (placaTolerante) {
        const [d1, meio, d3, d4] = placaTolerante[2].split('');
        const resto = digitos(d1) + meio + digitos(d3 + d4);
        if (/^\d[A-Z0-9]\d{2}$/.test(resto)) return placaTolerante[1] + resto;
    }

    const prefixoTolerante = up.match(PREFIXO_TOLERANTE);
    return prefixoTolerante ? prefixo(prefixoTolerante[1], digitos(prefixoTolerante[2]), maxLength) : null;
}

function prefixo(letras, num, maxLength) {
    if (!/^[A-Z]{2,3}$/.test(letras) || !/^\d{3}$/.test(num)) return null;
    const texto = `${letras}-${num}`;
    return texto.length > maxLength ? texto.substring(0, maxLength) : texto;
}

/** Só letras e números, em maiúsculas: "abc-1234" e "ABC1234" viram a mesma chave de busca. */
export function chaveDeBusca(texto) {
    return String(texto || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
}
