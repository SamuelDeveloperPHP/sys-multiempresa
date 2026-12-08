import test from 'node:test';
import assert from 'node:assert/strict';
import { situacaoDoAceite, rotuloDoEvento, eventoDoMotorista, haQuantoTempo } from '../../resources/js/Pages/Admin/Frota/Romaneios/acompanhamento.js';

const entrega = { version_id: 7, user_id: 4, disponibilizado_em: '2026-12-08T13:00:00+00:00', visualizado_em: null };

test('situação do aceite: não entregue, não aberto, aguardando e aceito', () => {
    assert.equal(situacaoDoAceite({ recebimentos: [] }, undefined).tipo, 'nao_entregue');
    assert.equal(situacaoDoAceite({ recebimentos: [] }, entrega).tipo, 'nao_aberto');
    const aberta = situacaoDoAceite({ recebimentos: [] }, { ...entrega, visualizado_em: '2026-12-08T13:05:00+00:00' });
    assert.equal(aberta.tipo, 'aguardando');
    assert.equal(aberta.abertoEm, '2026-12-08T13:05:00+00:00');
    const aceita = situacaoDoAceite({ recebimentos: [{ user_id: 4, recebido_em: '2026-12-08T13:10:00.000000Z' }] }, entrega);
    assert.equal(aceita.tipo, 'aceito');
    assert.equal(aceita.aceitoEm, '2026-12-08T13:10:00.000000Z');
    assert.equal(aceita.motoristaId, 4);
});

test('eventos do histórico com nome legível; tipo novo aparece como veio', () => {
    assert.equal(rotuloDoEvento('recebimento_confirmado'), 'Aceito pelo motorista');
    assert.equal(rotuloDoEvento('visualizado'), 'Aberto pelo motorista');
    assert.equal(rotuloDoEvento('sla_recebimento'), 'Prazo de aceite excedido');
    assert.equal(rotuloDoEvento('tipo_novo'), 'tipo_novo');
    assert.equal(eventoDoMotorista('recebimento_confirmado'), true);
    assert.equal(eventoDoMotorista('aprovar'), false);
});

test('há quanto tempo', () => {
    const agora = Date.parse('2026-12-08T15:10:00Z');
    assert.equal(haQuantoTempo('2026-12-08T15:09:40Z', agora), 'agora há pouco');
    assert.equal(haQuantoTempo('2026-12-08T15:00:00Z', agora), 'há 10 min');
    assert.equal(haQuantoTempo('2026-12-08T13:00:00Z', agora), 'há 2 h 10 min');
    assert.equal(haQuantoTempo('2026-12-08T13:10:00Z', agora), 'há 2 h');
    assert.equal(haQuantoTempo('2026-12-06T15:10:00Z', agora), 'há 2 dias');
    assert.equal(haQuantoTempo(null, agora), '');
});
