// resources/js/offline/indicadoresCombustivel.js
// -----------------------------------------------------------------------------
// Consumo de combustível e pegada de carbono a partir dos abastecimentos
// guardados no aparelho. Só soma: funciona sem rede.
//
// O servidor manda em cada abastecimento (IndicadoresAbastecimento.php):
//   unidade ('km' | 'hr'), leitura_anterior, co2_fossil e co2_biogenico (kg)
//   e co2_status ('calculado' | 'sem_fator' | 'nao_combustivel').
//
// Consumo pelo método do tanque cheio: os litros de um abastecimento repõem o
// que foi gasto desde a leitura anterior. Só entra o abastecimento com as duas
// leituras e consumo plausível, nos mesmos limites do painel (0,3 a 60 km/L e
// 0,5 a 300 L/h); leitura digitada errada não puxa a média.
//
// Pegada de carbono = CO₂ fóssil da queima. O biogênico (do etanol e do
// biodiesel da mistura) vem à parte, como no painel.
// -----------------------------------------------------------------------------

export const LIMITES = { kmPorLitro: [0.3, 60], litrosPorHora: [0.5, 300] };

const numero = (v) => {
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
};

const naoECombustivel = (a) => a.co2_status === 'nao_combustivel' || /^\s*arla\b/i.test(String(a.combustivel || ''));

/**
 * Para o formulário de abastecer: quanto rodou desde a leitura anterior e se
 * o consumo resultante cabe nos limites. Fora deles o abastecimento não entra
 * nas médias, então vale avisar enquanto o motorista ainda pode corrigir.
 * null quando ainda não dá para dizer (sem leitura anterior ou atual).
 */
export function conferirLeitura({ unidade = 'km', anterior, atual, litros, combustivel }) {
    const ant = numero(anterior);
    const atu = numero(atual);
    if (ant <= 0 || atu <= ant) return null;
    const trecho = atu - ant;
    const l = numero(litros);
    if (l <= 0 || naoECombustivel({ combustivel })) return { trecho, consumo: null, plausivel: true };
    const [min, max] = unidade === 'hr' ? LIMITES.litrosPorHora : LIMITES.kmPorLitro;
    const consumo = unidade === 'hr' ? l / trecho : trecho / l;
    return { trecho, consumo, plausivel: consumo >= min && consumo <= max };
}

/** Trecho rodado (km ou horas) que os litros deste abastecimento repõem, ou null. */
export function trechoDoAbastecimento(a) {
    const litros = numero(a?.quantidade);
    const anterior = numero(a?.leitura_anterior);
    if (!a || naoECombustivel(a) || litros <= 0 || anterior <= 0) return null;
    if (a.unidade === 'hr') {
        const horas = numero(a.hr_atual) - anterior;
        const porHora = horas > 0 ? litros / horas : 0;
        return porHora >= LIMITES.litrosPorHora[0] && porHora <= LIMITES.litrosPorHora[1]
            ? { unidade: 'hr', horas, litros } : null;
    }
    if (a.unidade !== 'km') return null;
    const km = numero(a.km_atual) - anterior;
    const porLitro = km > 0 ? km / litros : 0;
    return porLitro >= LIMITES.kmPorLitro[0] && porLitro <= LIMITES.kmPorLitro[1]
        ? { unidade: 'km', km, litros } : null;
}

export function indicadoresCombustivel(abastecimentos = []) {
    const r = {
        abastecimentos: 0, litros: 0, gasto: 0,
        km: 0, litrosRodando: 0, kmPorLitro: null,
        horas: 0, litrosTrabalhando: 0, litrosPorHora: null,
        co2Fossil: 0, co2Biogenico: 0, comCo2: 0, kgCo2PorKm: null,
        semCalculo: 0, aguardandoEnvio: 0,
    };
    let kmComCo2 = 0;
    let co2DosKm = 0;

    for (const a of abastecimentos) {
        if (!a || a._sync_status === 'pending_delete' || naoECombustivel(a)) continue;
        r.abastecimentos += 1;
        r.litros += numero(a.quantidade);
        r.gasto += numero(a.valor_total);

        // Criado ou editado no aparelho: o cálculo do servidor ainda não existe ou está velho.
        if (a._sync_status && a._sync_status !== 'synced') {
            r.aguardandoEnvio += 1;
            continue;
        }

        const calculado = a.co2_status === 'calculado';
        if (calculado) {
            r.co2Fossil += numero(a.co2_fossil);
            r.co2Biogenico += numero(a.co2_biogenico);
            r.comCo2 += 1;
        } else {
            r.semCalculo += 1;
        }

        const trecho = trechoDoAbastecimento(a);
        if (trecho?.unidade === 'km') {
            r.km += trecho.km;
            r.litrosRodando += trecho.litros;
            if (calculado) {
                kmComCo2 += trecho.km;
                co2DosKm += numero(a.co2_fossil);
            }
        } else if (trecho?.unidade === 'hr') {
            r.horas += trecho.horas;
            r.litrosTrabalhando += trecho.litros;
        }
    }

    if (r.km > 0 && r.litrosRodando > 0) r.kmPorLitro = r.km / r.litrosRodando;
    if (r.horas > 0) r.litrosPorHora = r.litrosTrabalhando / r.horas;
    if (kmComCo2 > 0) r.kgCo2PorKm = co2DosKm / kmComCo2;
    return r;
}

const br = (valor, casas) => valor.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });

/** "850 kg" até uma tonelada; depois "1,24 t". */
export function formatarCo2(kg) {
    const v = numero(kg);
    if (v >= 1000) return `${br(v / 1000, 2)} t`;
    return `${br(v, v < 10 ? 1 : 0)} kg`;
}

export function formatarConsumo(valor) {
    return valor == null ? '—' : br(valor, 1);
}
