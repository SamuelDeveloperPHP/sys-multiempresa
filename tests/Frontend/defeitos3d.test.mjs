import test from 'node:test';
import assert from 'node:assert/strict';
import { GRAVIDADES, campoParaHoras, duracao, frase, horasParaCampo, prazo } from '../../resources/js/utils/defeitos3d.js';

const agora = Date.parse('2026-12-26T12:00:00Z');
const defeito = (horas, status = 'aberto') => ({ status, prazo_em: new Date(agora + horas * 3600000).toISOString() });

test('prazo mostra atraso, urgência e some no defeito encerrado', () => {
  assert.equal(prazo(defeito(-50), agora).texto, 'Atrasado há 2 dias');
  assert.equal(prazo(defeito(-50), agora).vencido, true);
  assert.equal(prazo(defeito(5), agora).texto, 'Vence em 5 h');
  assert.equal(prazo(defeito(30), agora).texto, 'Vence em 1 dia');
  assert.equal(prazo(defeito(-50, 'resolvido'), agora), null);
  assert.equal(prazo({ status: 'aberto', prazo_em: null }, agora), null);
  assert.equal(duracao(60000), 'menos de 1 h');
});

test('prazo em horas vira dias e volta sem perder valor', () => {
  for (const h of [1, 24, 36, 48, 72, 168, 720]) assert.equal(campoParaHoras(horasParaCampo(h)), h);
  assert.deepEqual(horasParaCampo(72), { valor: 3, unidade: 'dias' });
  assert.deepEqual(horasParaCampo(24), { valor: 24, unidade: 'horas' });
});

test('histórico usa os nomes da tela', () => {
  assert.equal(frase({ tipo: 'situacao', de: 'aberto', para: 'resolvido' }), 'Situação: Aberto → Resolvido');
  assert.equal(frase({ tipo: 'responsavel', de: null, para: 'Ana' }), 'Responsável: ninguém → Ana');
  assert.equal(frase({ tipo: 'manutencao', de: '#7', para: null }), 'Saiu da manutenção #7');
  assert.deepEqual(Object.keys(GRAVIDADES), ['critica', 'alta', 'media', 'baixa']);
});
