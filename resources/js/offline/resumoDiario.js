// resources/js/offline/resumoDiario.js
// -----------------------------------------------------------------------------
// Resumo de um registro do diário de bordo para as telas do app.
//
// O registro chega em dois formatos: o do servidor (descricao, observacao,
// foto_url...) e o do aparelho, ainda não enviado (descricao_atividade,
// observacao_fechamento, arquivo_app_data_url...). As telas leem daqui para
// mostrar o mesmo texto nos dois casos.
// -----------------------------------------------------------------------------

const numero = (v) => {
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
};

const vazio = (v) => v === null || v === undefined || v === '';

/** Data de negócio em milissegundos, lendo os dígitos (sem conversão de fuso). */
function relogio(valor) {
    const m = String(valor || '').match(/(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
    return m ? Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)) : null;
}

/** Minutos entre duas datas de negócio; null se faltar uma delas ou se o fim vier antes. */
export function minutosEntre(inicio, fim) {
    const a = relogio(inicio);
    const b = relogio(fim);
    if (a === null || b === null || b < a) return null;
    return Math.floor((b - a) / 60000);
}

/**
 * @param {object} d  registro do diário (servidor ou aparelho)
 * @param {object} [opcoes]
 * @param {boolean|null} [opcoes.porHora]  máquina medida em horímetro; sem
 *        o veículo à mão, vale o que o registro tiver preenchido.
 */
export function resumoDoDiario(d, { porHora = null } = {}) {
    const aberto = String(d?.ciclo_status || '').toUpperCase() === 'ABERTO';
    const temKm = !vazio(d?.km_inicial) || !vazio(d?.km_final);
    const temHr = !vazio(d?.hr_inicial) || !vazio(d?.hr_final);
    const usaHora = porHora ?? (temHr && !temKm);

    const inicial = numero(usaHora ? d?.hr_inicial : d?.km_inicial);
    const final = numero(usaHora ? d?.hr_final : d?.km_final);
    const inicio = d?.horario_inicial || d?.data || null;
    const fim = d?.horario_final || null;

    let minutos = null;
    if (!aberto) {
        minutos = vazio(d?.horas_trabalhadas_minutos)
            ? minutosEntre(inicio, fim)
            : numero(d.horas_trabalhadas_minutos);
    }

    return {
        aberto,
        unidade: usaHora ? 'h' : 'km',
        inicio,
        fim,
        inicial: inicial > 0 ? inicial : null,
        final: final > 0 ? final : null,
        // Só com o ciclo fechado e a leitura final coerente com a inicial.
        percorrido: !aberto && inicial > 0 && final >= inicial ? final - inicial : null,
        minutos,
        descricao: d?.descricao || d?.descricao_atividade || '',
        observacao: d?.observacao || d?.observacao_fechamento || '',
        fotoAbertura: d?.arquivo_app_data_url || d?.foto_url || null,
        fotoFechamento: d?.arquivo_fechamento_data_url || d?.foto_fechamento_url || null,
    };
}
