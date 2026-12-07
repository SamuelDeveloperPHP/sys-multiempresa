import test from 'node:test';
import assert from 'node:assert/strict';
import { resolveVehicleSection } from '../../resources/js/Pages/Admin/Frota/Veiculos/vehicle-navigation.js';

test('preserva links diretos das seções antigas', () => {
    assert.equal(resolveVehicleSection('#pneus').area.id, 'manutencao');
    assert.equal(resolveVehicleSection('#depreciacao').area.id, 'custos');
    assert.equal(resolveVehicleSection('#docs_legais').area.id, 'documentacao');
});
test('permite abrir e recarregar uma seção dentro de sua área', () => {
    const view = resolveVehicleSection('#custos/abastecimentos');
    assert.equal(view.area.id, 'custos');
    assert.equal(view.section.id, 'abastecimentos');
    assert.equal(resolveVehicleSection('#documentacao').section.id, 'docs_legais');
});
test('seção desconhecida volta para uma área válida sem renderizar conteúdo arbitrário', () => {
    assert.equal(resolveVehicleSection('#manutencao/desconhecida').section.id, 'preventivas');
    assert.equal(resolveVehicleSection('#inexistente').section.id, 'detalhes');
    assert.equal(resolveVehicleSection().area.id, 'operacao');
});
