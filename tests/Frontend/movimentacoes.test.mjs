import test from 'node:test';
import assert from 'node:assert/strict';
import {
    hojeIso, dataCurta, situacaoDaMovimentacao, pontaDoTrajeto, ordenarMovimentacoes,
} from '../../resources/js/offline/movimentacoes.js';

const hoje = '2026-12-08';

test('situação da locação sai das datas', () => {
    assert.equal(situacaoDaMovimentacao({ data_inicio: '2026-12-01', data_fim: '2026-12-05' }, hoje).rotulo, 'Encerrada');
    assert.equal(situacaoDaMovimentacao({ data_inicio: '2026-12-10' }, hoje).rotulo, 'Agendada');
    assert.equal(situacaoDaMovimentacao({ data_inicio: '2026-12-01', data_prevista: '2026-12-07' }, hoje).rotulo, 'Atrasada');
    assert.equal(situacaoDaMovimentacao({ data_inicio: '2026-12-01', data_prevista: '2026-12-08' }, hoje).rotulo, 'Em andamento');
    assert.equal(situacaoDaMovimentacao({ data_inicio: '2026-12-08' }, hoje).rotulo, 'Em andamento');
    // Registro antigo do aparelho, com data e hora.
    assert.equal(situacaoDaMovimentacao({ data_inicio: '2026-12-09T00:00:00.000000Z' }, hoje).rotulo, 'Agendada');
});

test('datas curtas e hoje no formato da locação', () => {
    assert.equal(dataCurta('2026-12-01'), '01/12/26');
    assert.equal(dataCurta(null), null);
    assert.equal(hojeIso(new Date(2026, 0, 5, 23, 59)), '2026-01-05');
});

test('ponta do trajeto junta filial e cidade, o que houver', () => {
    assert.equal(pontaDoTrajeto({ cidade: 'Manaus', uf: 'AM' }, 'Obra Norte'), 'Obra Norte · Manaus/AM');
    assert.equal(pontaDoTrajeto(null, 'Matriz'), 'Matriz');
    assert.equal(pontaDoTrajeto({ cidade: 'Campinas', uf: 'SP' }, null), 'Campinas/SP');
    assert.equal(pontaDoTrajeto(null, null), 'Não informado');
});

test('mais recente primeiro, empate pelo número', () => {
    const lista = [
        { id: 1, data_inicio: '2026-10-01' },
        { id: 3, data_inicio: '2026-12-01' },
        { id: 2, data_inicio: '2026-12-01' },
        { id: 4, data_inicio: null },
    ];
    assert.deepEqual(ordenarMovimentacoes(lista).map((l) => l.id), [3, 2, 1, 4]);
});
