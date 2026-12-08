import test from 'node:test';
import assert from 'node:assert/strict';
import { indicadoresCombustivel, trechoDoAbastecimento, conferirLeitura, formatarCo2, formatarConsumo } from '../../resources/js/offline/indicadoresCombustivel.js';

const sincronizado = (dados) => ({ _sync_status: 'synced', co2_status: 'calculado', ...dados });

test('consumo usa o trecho desde o abastecimento anterior e os litros que o repõem', () => {
    const r = indicadoresCombustivel([
        sincronizado({ unidade: 'km', leitura_anterior: 1000, km_atual: 1800, quantidade: 100, valor_total: 600, co2_fossil: 221.255, co2_biogenico: 36.465 }),
        sincronizado({ unidade: 'km', leitura_anterior: 1800, km_atual: 2400, quantidade: 100, valor_total: 610, co2_fossil: 221.255, co2_biogenico: 36.465 }),
    ]);
    assert.equal(r.abastecimentos, 2);
    assert.equal(r.litros, 200);
    assert.equal(r.gasto, 1210);
    assert.equal(r.km, 1400);
    assert.equal(r.kmPorLitro, 7);
    assert.equal(r.litrosPorHora, null);
    assert.ok(Math.abs(r.co2Fossil - 442.51) < 1e-9);
    assert.ok(Math.abs(r.co2Biogenico - 72.93) < 1e-9);
    assert.ok(Math.abs(r.kgCo2PorKm - 442.51 / 1400) < 1e-12);
});

test('máquinas por horímetro dão litros por hora, separado do km/L', () => {
    const r = indicadoresCombustivel([
        sincronizado({ unidade: 'hr', leitura_anterior: 200, hr_atual: 210, quantidade: 150, co2_fossil: 331.88 }),
        sincronizado({ unidade: 'km', leitura_anterior: 100, km_atual: 500, quantidade: 40, co2_fossil: 60.166 }),
    ]);
    assert.equal(r.litrosPorHora, 15);
    assert.equal(r.horas, 10);
    assert.equal(r.kmPorLitro, 10);
    // kg por km só com o CO₂ dos abastecimentos que têm trecho em km.
    assert.ok(Math.abs(r.kgCo2PorKm - 60.166 / 400) < 1e-12);
});

test('leitura que falta ou consumo impossível não entram na média', () => {
    assert.equal(trechoDoAbastecimento(sincronizado({ unidade: 'km', leitura_anterior: null, km_atual: 900, quantidade: 50 })), null);
    assert.equal(trechoDoAbastecimento(sincronizado({ unidade: 'km', leitura_anterior: 1000, km_atual: 900, quantidade: 50 })), null);
    // 5.000 km com 50 L = 100 km/L: leitura digitada errada.
    assert.equal(trechoDoAbastecimento(sincronizado({ unidade: 'km', leitura_anterior: 1000, km_atual: 6000, quantidade: 50 })), null);
    const r = indicadoresCombustivel([
        sincronizado({ unidade: 'km', leitura_anterior: 1000, km_atual: 6000, quantidade: 50, co2_fossil: 110 }),
        sincronizado({ unidade: 'km', leitura_anterior: 1000, km_atual: 1400, quantidade: 50, co2_fossil: 110 }),
    ]);
    assert.equal(r.kmPorLitro, 8);
    assert.equal(r.litros, 100, 'Os litros contam no total mesmo sem trecho válido.');
    assert.equal(r.co2Fossil, 220);
});

test('Arla 32 e excluídos ficam fora; pendentes e sem fator são contados à parte', () => {
    const r = indicadoresCombustivel([
        sincronizado({ co2_status: 'nao_combustivel', combustivel: 'Arla 32', quantidade: 20, valor_total: 80 }),
        { _sync_status: 'pending', combustivel: 'ARLA 32', quantidade: 10 },
        { _sync_status: 'pending_delete', combustivel: 'Diesel S10', quantidade: 300, valor_total: 1800 },
        { _sync_status: 'pending', combustivel: 'Diesel S10', unidade: 'km', km_atual: 3000, quantidade: 60, valor_total: 360 },
        sincronizado({ co2_status: 'sem_fator', combustivel: 'GNV', quantidade: 15, valor_total: 70, co2_fossil: null }),
    ]);
    assert.equal(r.abastecimentos, 2);
    assert.equal(r.litros, 75);
    assert.equal(r.gasto, 430);
    assert.equal(r.aguardandoEnvio, 1);
    assert.equal(r.semCalculo, 1);
    assert.equal(r.comCo2, 0);
    assert.equal(r.co2Fossil, 0);
    assert.equal(r.kmPorLitro, null);
});

test('conferência da leitura no formulário avisa consumo impossível', () => {
    assert.equal(conferirLeitura({ anterior: 0, atual: 1500, litros: 50 }), null, 'Sem leitura anterior não há trecho.');
    assert.equal(conferirLeitura({ anterior: 1000, atual: 900, litros: 50 }), null);
    assert.deepEqual(conferirLeitura({ anterior: 41580, atual: 42180 }), { trecho: 600, consumo: null, plausivel: true });
    const certo = conferirLeitura({ anterior: 41580, atual: 42180, litros: 92 });
    assert.equal(certo.plausivel, true);
    assert.ok(Math.abs(certo.consumo - 600 / 92) < 1e-12);
    // Um dígito a mais no KM: 6.000 km com 92 L.
    assert.equal(conferirLeitura({ anterior: 41580, atual: 47580, litros: 92 }).plausivel, false);
    // Máquina: 140 L em 11 h = 12,7 L/h; em 0,1 h seriam 1.400 L/h.
    assert.equal(conferirLeitura({ unidade: 'hr', anterior: 1502, atual: 1513, litros: 140 }).plausivel, true);
    assert.equal(conferirLeitura({ unidade: 'hr', anterior: 15020, atual: 15021, litros: 600 }).plausivel, false);
    // Arla não é consumo de combustível: só o trecho.
    assert.deepEqual(conferirLeitura({ anterior: 100, atual: 50000, litros: 20, combustivel: 'Arla 32' }), { trecho: 49900, consumo: null, plausivel: true });
});

test('formatos em português', () => {
    assert.equal(formatarCo2(850.4), '850 kg');
    assert.equal(formatarCo2(4.25), '4,3 kg');
    assert.equal(formatarCo2(1236), '1,24 t');
    assert.equal(formatarConsumo(null), '—');
    assert.equal(formatarConsumo(2.456), '2,5');
});
