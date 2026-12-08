import test from 'node:test';
import assert from 'node:assert/strict';
import {
    temSequenciaNumerica, forcaDaSenha, regrasDaNovaSenha, errosDaTroca,
} from '../../resources/js/offline/regrasDeSenha.js';

test('letras de qualquer caixa valem, como no servidor', () => {
    assert.deepEqual(errosDaTroca({ atual: 'x', nova: 'CAMINHAO25', confirmacao: 'CAMINHAO25' }), {});
    assert.deepEqual(errosDaTroca({ atual: 'x', nova: 'caminhão25', confirmacao: 'caminhão25' }), {});
});

test('cada campo diz o que falta', () => {
    assert.deepEqual(Object.keys(errosDaTroca({ atual: '', nova: '', confirmacao: '' })), ['atual', 'nova', 'confirmacao']);
    assert.match(errosDaTroca({ atual: 'x', nova: 'abc12', confirmacao: 'abc12' }).nova, /8 caracteres/);
    assert.match(errosDaTroca({ atual: 'x', nova: 'somenteletras', confirmacao: 'somenteletras' }).nova, /letras e números/);
    assert.match(errosDaTroca({ atual: 'x', nova: 'senha1234', confirmacao: 'senha1234' }).nova, /sequências/);
    assert.match(errosDaTroca({ atual: 'x', nova: 'Patio2026x', confirmacao: 'Patio2026y' }).confirmacao, /não são iguais/);
});

test('sequência numérica sobe ou desce, com 4 dígitos', () => {
    assert.equal(temSequenciaNumerica('ab1234'), true);
    assert.equal(temSequenciaNumerica('x9876y'), true);
    assert.equal(temSequenciaNumerica('a123b'), false);
    assert.equal(temSequenciaNumerica('1357'), false);
});

test('força da senha e regras para a lista na tela', () => {
    assert.equal(forcaDaSenha(''), 0);
    assert.equal(forcaDaSenha('Abcd1234!'), 1, 'sequência segura a força em 1');
    assert.equal(forcaDaSenha('Pátio#2026x'), 4);
    assert.deepEqual(regrasDaNovaSenha('CAMINHAO25').map((r) => r.ok), [true, true, true]);
    assert.deepEqual(regrasDaNovaSenha('').map((r) => r.ok), [false, false, false]);
});
