// Avisos de defeito 3D novo no painel (sino do topo e contador do menu).
// Uma consulta só para a tela inteira: o sino e o menu leem o mesmo estado.
// Consulta /avisos a cada minuto, só com a aba visível, e de novo ao voltar para ela.
import { useEffect, useState } from 'react';
import axios from 'axios';

const INTERVALO_MS = 60 * 1000;

let estado = null; // { nao_lidos, ultimos } | null (sem o módulo)
let timer = null;
const ouvintes = new Set();

function publicar(novo, { avisarTela = true } = {}) {
    const antes = estado?.nao_lidos ?? null;
    estado = novo;
    ouvintes.forEach((f) => f(estado));
    if (avisarTela && antes !== null && novo && novo.nao_lidos > antes) {
        // Chegou defeito novo: a tela de Defeitos 3D recarrega a lista.
        window.dispatchEvent(new CustomEvent('avisos:defeitos3d', { detail: novo }));
    }
}

async function consultar() {
    if (document.visibilityState === 'hidden') return;
    try {
        const { data } = await axios.get('/avisos', { headers: { Accept: 'application/json' } });
        publicar(data?.defeitos3d ?? null);
    } catch {
        // Sem rede ou sessão expirada: mantém o último número.
    }
}

function aoVoltar() {
    if (document.visibilityState === 'visible') consultar();
}

function iniciar() {
    timer = setInterval(consultar, INTERVALO_MS);
    document.addEventListener('visibilitychange', aoVoltar);
}

function parar() {
    clearInterval(timer);
    timer = null;
    document.removeEventListener('visibilitychange', aoVoltar);
}

/**
 * @param {number|null|undefined} inicial  contagem que veio com a página (auth.avisos.defeitos3d);
 *                                         null/undefined = o usuário não tem o módulo
 * @returns {{ nao_lidos: number, ultimos?: Array }|null}
 */
export default function useAvisosDefeitos3D(inicial) {
    const temModulo = inicial !== null && inicial !== undefined;
    const [valor, setValor] = useState(() => (temModulo ? estado ?? { nao_lidos: inicial } : null));

    // A contagem que vem com cada página é a mais nova.
    useEffect(() => {
        if (temModulo && estado?.nao_lidos !== inicial) {
            publicar({ nao_lidos: inicial, ultimos: estado?.ultimos }, { avisarTela: false });
        }
    }, [temModulo, inicial]);

    useEffect(() => {
        if (!temModulo) return undefined;
        ouvintes.add(setValor);
        if (ouvintes.size === 1) iniciar();
        return () => {
            ouvintes.delete(setValor);
            if (ouvintes.size === 0) parar();
        };
    }, [temModulo]);

    return temModulo ? valor : null;
}

/** Consulta agora (ao abrir o sino ou depois de ler um defeito no painel). */
export function atualizarAvisosDefeitos3D() {
    return consultar();
}
