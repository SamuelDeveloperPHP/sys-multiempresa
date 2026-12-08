import test from 'node:test';
import assert from 'node:assert/strict';
import { resumoDoDiario, minutosEntre } from '../../resources/js/offline/resumoDiario.js';

test('diário fechado do servidor: distância, tempo e textos', () => {
    const r = resumoDoDiario({
        ciclo_status: 'FECHADO',
        data: '2026-12-08T07:30:00+00:00',
        horario_inicial: '2026-12-08T07:30:00+00:00',
        horario_final: '2026-12-08T17:45:00+00:00',
        horas_trabalhadas_minutos: 615,
        km_inicial: 42180, km_final: 42310,
        descricao: 'Transporte de brita para a obra', observacao: 'Pneu traseiro baixo',
        foto_url: '/storage/a.jpg', foto_fechamento_url: '/storage/b.jpg',
    });
    assert.equal(r.aberto, false);
    assert.equal(r.unidade, 'km');
    assert.equal(r.percorrido, 130);
    assert.equal(r.minutos, 615);
    assert.equal(r.descricao, 'Transporte de brita para a obra');
    assert.equal(r.observacao, 'Pneu traseiro baixo');
    assert.equal(r.fotoAbertura, '/storage/a.jpg');
    assert.equal(r.fotoFechamento, '/storage/b.jpg');
});

test('diário aberto no aparelho usa os nomes do formulário e ainda não tem distância nem tempo', () => {
    const r = resumoDoDiario({
        ciclo_status: 'ABERTO',
        data: '2026-12-08 07:30:12', horario_inicial: '2026-12-08 07:30:12',
        km_inicial: 42180, km_final: null,
        descricao_atividade: 'Levar equipe ao canteiro',
        arquivo_app_data_url: 'data:image/jpeg;base64,AAAA',
        _sync_status: 'pending_create',
    });
    assert.equal(r.aberto, true);
    assert.equal(r.inicial, 42180);
    assert.equal(r.final, null);
    assert.equal(r.percorrido, null);
    assert.equal(r.minutos, null);
    assert.equal(r.descricao, 'Levar equipe ao canteiro');
    assert.equal(r.fotoAbertura, 'data:image/jpeg;base64,AAAA');
});

test('máquina medida em horímetro', () => {
    const r = resumoDoDiario({ ciclo_status: 'FECHADO', hr_inicial: 1520, hr_final: 1528, horas_trabalhadas_minutos: 480 });
    assert.equal(r.unidade, 'h');
    assert.equal(r.percorrido, 8);
    // O veículo pode dizer a unidade quando o registro tem as duas leituras.
    assert.equal(resumoDoDiario({ km_inicial: 10, hr_inicial: 5, hr_final: 9 }, { porHora: true }).unidade, 'h');
});

test('sem minutos gravados, o tempo sai dos horários, lidos como foram anotados', () => {
    const r = resumoDoDiario({
        ciclo_status: 'FECHADO',
        horario_inicial: '2026-12-08T07:30:00+00:00',
        horario_final: '2026-12-08 09:05:59',
    });
    assert.equal(r.minutos, 95);
    assert.equal(minutosEntre('2026-12-08 10:00', '2026-12-08 09:00'), null);
    assert.equal(minutosEntre(null, '2026-12-08 09:00'), null);
});

test('leitura final menor que a inicial não vira distância', () => {
    const r = resumoDoDiario({ ciclo_status: 'FECHADO', km_inicial: 500, km_final: 480 });
    assert.equal(r.percorrido, null);
});
