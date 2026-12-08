// resources/js/offline/movimentacoes.js
// -----------------------------------------------------------------------------
// Locações do app de campo. Cada locação é uma movimentação do veículo (de onde
// saiu, para onde foi), a mesma tela "Movimentações" do painel. Funções puras,
// testadas em tests/Frontend/movimentacoes.test.mjs.
// -----------------------------------------------------------------------------

import { lugarCurto } from './romaneiosProntos.js';

/** Data de hoje no aparelho, AAAA-MM-DD (as datas da locação não têm hora). */
export function hojeIso(agora = new Date()) {
    const p = (n) => String(n).padStart(2, '0');
    return `${agora.getFullYear()}-${p(agora.getMonth() + 1)}-${p(agora.getDate())}`;
}

/** "AAAA-MM-DD" vira "DD/MM/AA"; sem data, null. */
export function dataCurta(iso) {
    const m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : null;
}

/**
 * Situação para o motorista, só pelas datas:
 * encerrada (tem data de fim), agendada (começa depois de hoje), atrasada
 * (passou da data prevista sem encerrar) ou em andamento.
 */
export function situacaoDaMovimentacao(l, hoje = hojeIso()) {
    const inicio = String(l?.data_inicio || '').slice(0, 10);
    const prevista = String(l?.data_prevista || '').slice(0, 10);
    if (l?.data_fim) return { rotulo: 'Encerrada', tom: 'fim' };
    if (inicio && inicio > hoje) return { rotulo: 'Agendada', tom: 'agendada' };
    if (prevista && prevista < hoje) return { rotulo: 'Atrasada', tom: 'atrasada' };
    return { rotulo: 'Em andamento', tom: 'ativa' };
}

/** Uma ponta do trajeto em texto curto: "Filial · Cidade/UF", o que houver. */
export function pontaDoTrajeto(endereco, filial) {
    const lugar = endereco ? lugarCurto(endereco) : '—';
    const partes = [filial, lugar !== '—' ? lugar : null].filter(Boolean);
    return partes.length ? partes.join(' · ') : 'Não informado';
}

/** Mais recente primeiro: pela data de início e, no mesmo dia, pelo número. */
export function ordenarMovimentacoes(lista) {
    return [...(lista || [])].sort((a, b) => {
        const da = String(a.data_inicio || ''), db = String(b.data_inicio || '');
        if (da !== db) return da < db ? 1 : -1;
        return Number(b.id || 0) - Number(a.id || 0);
    });
}
