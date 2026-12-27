import test from 'node:test';
import assert from 'node:assert/strict';
import { precisaEsperar, tempoLimite } from '../../resources/js/offline/envio.js';
import { abertoNaPeca, corDoPonto, juntarFotos, porPeca } from '../../resources/js/utils/defeitos3d.js';

test('envio com foto ganha mais tempo, com teto', () => {
  assert.ok(tempoLimite({ a: 1 }) < 15100);
  assert.equal(tempoLimite(null), 15000);
  assert.ok(tempoLimite({ foto: 'x'.repeat(300000) }) >= 35000);
  assert.equal(tempoLimite({ foto: 'x'.repeat(9000000) }), 180000);
});

test('a foto espera o defeito entrar no servidor', () => {
  for (const status of ['pending', 'sending', 'failed', 'rejected']) assert.equal(precisaEsperar([{ op: 'create', status }]), true);
  assert.equal(precisaEsperar([{ op: 'create', status: 'completed' }]), false);
  assert.equal(precisaEsperar([]), false); // já saiu da fila
});

test('fotos do aparelho e do servidor aparecem uma vez só', () => {
  const d = { client_uuid: 'u1', fotos: [{ id: 7, url: '/f/7', momento: 'conserto' }] };
  const fotos = juntarFotos(d, [
    { id: 7, defeito_uuid: 'u1', url: '/f/7' }, { id: 'a', defeito_uuid: 'u1', dataUrl: 'data:x' }, { id: 'b', defeito_uuid: 'u2', dataUrl: 'data:y' },
  ]);
  assert.deepEqual(fotos.map((f) => [f.id, f.src, f.pendente, f.momento]), [[7, '/f/7', false, 'conserto'], ['a', 'data:x', true, 'defeito']]);
  assert.deepEqual(juntarFotos({ client_uuid: null }, [{ id: 'a', defeito_uuid: undefined, dataUrl: 'x' }]), []);
});

test('peças com mais defeitos em aberto vêm primeiro e o repetido é reconhecido', () => {
  const lista = [
    { id: 1, parte_nome: 'porta', peca: 'Porta', status: 'resolvido' }, { id: 2, parte_nome: 'porta', peca: 'Porta', status: 'resolvido' },
    { id: 3, parte_nome: 'freio', peca: 'Freio', status: 'em_andamento', gravidade: 'critica' }, { id: 4, parte_nome: null, peca: null, status: 'resolvido' },
  ];
  assert.deepEqual(porPeca(lista).map((g) => [g.nome, g.defeitos.length, g.abertos]), [['Freio', 1, 1], ['Porta', 2, 0], ['Sem peça marcada', 1, 0]]);
  assert.equal(abertoNaPeca(lista, 'freio').id, 3);
  assert.equal(abertoNaPeca(lista, 'porta'), null);
  assert.equal(abertoNaPeca(lista, null), null);
  assert.notEqual(corDoPonto(lista[2]), corDoPonto(lista[0]));
});
