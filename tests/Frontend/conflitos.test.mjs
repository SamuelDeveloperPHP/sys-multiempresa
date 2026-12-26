import test from 'node:test';
import assert from 'node:assert/strict';
import { aplicarEscolhas, baseDoRegistro, ehConflito, gruposDoConflito, idEmTexto, juntarEdicao, semEnvioAberto, valorLegivel } from '../../resources/js/offline/conflitos.js';

const registro = { id: 7, fornecedor: 'Matriz', quantidade: 50, respostas: [{ item_id: 1, ok: true }, { item_id: 2, ok: false, obs: 'Do sistema' }] };
const conflito = {
    registro,
    campos: [
        { campo: 'fornecedor', grupo: 'fornecedor', tipo: 'texto', chaves: ['fornecedor'] },
        { campo: 'quantidade', grupo: 'valor', tipo: 'numero', chaves: ['quantidade'] },
        { campo: 'valor_total', grupo: 'valor', tipo: 'dinheiro', chaves: ['valor_total'] },
        { campo: 'respostas.2', grupo: 'respostas.2', tipo: 'resposta', chaves: [] },
    ],
};

test('a base é o registro do servidor, sem os campos do aparelho', () => {
    assert.deepEqual(baseDoRegistro({ id: 1, km: 5, _sync_status: 'synced', _local_id: null }), { id: 1, km: 5 });
    assert.equal(baseDoRegistro({ id: 1, _sync_status: 'pending_update' }), null);
    assert.equal(baseDoRegistro(undefined), null);
});

test('a segunda edição mantém a base da primeira', () => {
    const base = { id: 1, km: 5 };
    assert.deepEqual(juntarEdicao({ km: 6, _base: base, _resolvido: true }, { obs: 'x', km: 7 }), { km: 7, obs: 'x', _base: base });
    assert.equal('_base' in juntarEdicao({ km: 6 }, { km: 7 }), false);
});

test('só o 409 com campos é conflito; troca de empresa não é', () => {
    assert.equal(ehConflito(409, { code: 'conflito', data: conflito }), true);
    assert.equal(ehConflito(409, { code: 'mobile_context_changed' }), false);
    assert.equal(ehConflito(422, { code: 'conflito', data: conflito }), false);
});

test('campos dependentes formam uma escolha só', () => {
    assert.deepEqual(gruposDoConflito(conflito).map((g) => [g.grupo, g.campos.length]), [['fornecedor', 1], ['valor', 2], ['respostas.2', 1]]);
    assert.deepEqual(gruposDoConflito(null), []);
});

test('o que fica do sistema sai do envio e a base passa a ser a versão vista', () => {
    const payload = { fornecedor: 'Meu', quantidade: 60, valor_total: 360, km_atual: 9, respostas: [{ item_id: 1, ok: false }, { item_id: 2, ok: true }], _base: { id: 7 } };
    const novo = aplicarEscolhas(payload, conflito, { fornecedor: 'meu', valor: 'servidor', 'respostas.2': 'servidor' });
    assert.deepEqual(novo, { fornecedor: 'Meu', km_atual: 9, respostas: [{ item_id: 1, ok: false }, registro.respostas[1]], _base: registro, _resolvido: true });
    assert.equal(payload.quantidade, 60); // o envio original não é alterado
});

test('baixar não troca registro com envio em aberto', () => {
    assert.deepEqual(semEnvioAberto([{ id: 1 }, { id: 2 }], new Set(['2'])), [{ id: 1 }]);
});

test('valores aparecem como a pessoa lê', () => {
    assert.equal(valorLegivel({ tipo: 'data' }, '2026-12-20T10:32:45+00:00'), '20/12/2026 10:32');
    assert.equal(valorLegivel({ tipo: 'dinheiro' }, 300), 'R$ 300,00');
    assert.equal(valorLegivel({ tipo: 'numero' }, '1234.50'), '1.234,5');
    assert.equal(valorLegivel({ tipo: 'texto' }, null), 'Em branco');
    assert.equal(valorLegivel({ tipo: 'numero' }, 0), '0');
    assert.equal(valorLegivel({ tipo: 'situacao' }, 'ENCERRADO'), 'Fechado');
    assert.equal(valorLegivel({ tipo: 'resposta' }, { ok: false, obs: 'Careca', foto: true }), 'Não conforme, Careca, com foto');
});

test('id vindo da URL é reconhecido; id criado no aparelho não', () => {
    assert.deepEqual([idEmTexto('12'), idEmTexto(12), idEmTexto('abastecimentos_12-ab'), idEmTexto('')], [true, false, false, false]);
});
