import test from 'node:test';
import assert from 'node:assert/strict';
import {
    esperaAceite, romaneiosParaAceitar, romaneiosEmAndamento, novosParaAvisar,
    estadoParaMotorista, lugarCurto, numeroBr,
} from '../../resources/js/offline/romaneiosProntos.js';

const disponivel = { id: 10, current: true, status: 'disponibilizado', revision: 3, as_of: '2026-12-08T10:00:00Z' };

test('romaneio disponibilizado sem aceite espera o aceite do motorista', () => {
    assert.equal(esperaAceite(disponivel, undefined, []), true);
    assert.equal(esperaAceite({ ...disponivel, receipt: { recebido_em: '2026-12-08T09:00:00Z' } }, undefined, []), false);
    assert.equal(esperaAceite({ ...disponivel, current: false }, undefined, []), false);
    assert.equal(esperaAceite({ ...disponivel, status: 'recebido' }, undefined, []), false);
});

test('aceite guardado no aparelho (pendente ou recusado) tira da lista de aceitar e vai para em andamento', () => {
    const pendente = { version_id: 10, _sync_status: 'pending_create' };
    const recusado = { version_id: 10, _sync_status: 'rejected' };
    assert.deepEqual(romaneiosParaAceitar([disponivel], [pendente], []), []);
    assert.deepEqual(romaneiosParaAceitar([disponivel], [recusado], []), []);
    assert.deepEqual(romaneiosEmAndamento([disponivel], [pendente], []).map((r) => r.id), [10]);
    assert.deepEqual(romaneiosParaAceitar([disponivel], [{ version_id: 99, _sync_status: 'pending_create' }], []).map((r) => r.id), [10]);
});

test('em andamento: aceitos e em execução vigentes; concluídos, cancelados e versões antigas ficam de fora', () => {
    const records = [
        { id: 1, current: true, status: 'recebido' },
        { id: 2, current: true, status: 'em_execucao' },
        { id: 3, current: true, status: 'concluido' },
        { id: 4, current: false, status: 'cancelado' },
        { id: 5, current: false, status: 'em_execucao' },
        disponivel,
    ];
    assert.deepEqual(romaneiosEmAndamento(records, [], []).map((r) => r.id), [1, 2]);
    assert.deepEqual(romaneiosParaAceitar(records, [], []).map((r) => r.id), [10]);
});

test('ação confirmada pelo servidor depois da lista também tira o romaneio do aceite', () => {
    const aceitoDepois = { version_id: 10, _sync_status: 'synced', server_status: 'recebido', server_revision: 4, recebido_em: '2026-12-08T10:05:00Z' };
    assert.equal(esperaAceite(disponivel, aceitoDepois, []), false);
});

test('só avisa no celular o que ainda não foi avisado', () => {
    const pendentes = [{ id: 1 }, { id: 2 }, { id: 3 }];
    assert.deepEqual(novosParaAvisar(pendentes, [1, 3]).map((r) => r.id), [2]);
    assert.deepEqual(novosParaAvisar(pendentes, []).map((r) => r.id), [1, 2, 3]);
    assert.deepEqual(novosParaAvisar([], [1]), []);
});

test('estado na visão do motorista', () => {
    assert.deepEqual(estadoParaMotorista(disponivel, 'disponibilizado'), { texto: 'Aguardando seu aceite', tom: 'aceite' });
    assert.equal(estadoParaMotorista({ current: true }, 'recebido').texto, 'Aceito');
    assert.equal(estadoParaMotorista({ current: false, status: 'cancelado' }, 'cancelado').tom, 'cancelado');
    assert.equal(estadoParaMotorista({ current: false, status: 'em_aprovacao' }, 'em_aprovacao').texto, 'Em revisão');
    assert.equal(estadoParaMotorista({ current: false, status: 'disponibilizado' }, 'disponibilizado').texto, 'Versão substituída');
    assert.equal(estadoParaMotorista(disponivel, 'disponibilizado', { _sync_status: 'pending_create' }).texto, 'Aceite não enviado');
    assert.equal(estadoParaMotorista(disponivel, 'disponibilizado', { _sync_status: 'rejected' }).texto, 'Aceite recusado');
    assert.equal(estadoParaMotorista({ current: true }, 'recebido', { _sync_status: 'synced' }).texto, 'Aceito');
});

test('lugar curto e números no formato brasileiro', () => {
    assert.equal(lugarCurto({ logradouro: 'Rua A', cidade: 'Goiânia', uf: 'GO' }), 'Goiânia/GO');
    assert.equal(lugarCurto({ logradouro: 'Rua A' }), 'Rua A');
    assert.equal(lugarCurto(null), '—');
    assert.equal(numeroBr('1234.5'), '1.234,5');
    assert.equal(numeroBr(''), '—');
    assert.equal(numeroBr('abc'), 'abc');
});
