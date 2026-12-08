import test from 'node:test';
import assert from 'node:assert/strict';
import { extrairPlacaOuPrefixo, chaveDeBusca } from '../../resources/js/Components/Mobile/lerPlacaOuPrefixo.js';

test('placa Mercosul e antiga vêm antes do prefixo', () => {
    assert.equal(extrairPlacaOuPrefixo('BRASIL\nABC1D23'), 'ABC1D23');
    assert.equal(extrairPlacaOuPrefixo('abc-1234'), 'ABC1234');
    // Sem a placa primeiro, "ABC1234" viraria o prefixo inexistente "ABC-123".
    assert.equal(extrairPlacaOuPrefixo('ABC 1234'), 'ABC1234');
});

test('prefixo da frota continua funcionando', () => {
    assert.equal(extrairPlacaOuPrefixo('AC-001'), 'AC-001');
    assert.equal(extrairPlacaOuPrefixo('cb 014'), 'CB-014');
    // OCR trocou zero por O no número do prefixo.
    assert.equal(extrairPlacaOuPrefixo('AC-OO1'), 'AC-001');
});

test('OCR com letra no lugar de número na placa é corrigido onde só cabe número', () => {
    assert.equal(extrairPlacaOuPrefixo('QWE7FB9'), 'QWE7F89');
    assert.equal(extrairPlacaOuPrefixo('RTA4E5G'), 'RTA4E56');
    assert.equal(extrairPlacaOuPrefixo('texto sem placa'), null);
    assert.equal(extrairPlacaOuPrefixo(''), null);
});

test('busca compara só letras e números', () => {
    assert.equal(chaveDeBusca('abc-1234'), 'ABC1234');
    assert.equal(chaveDeBusca(' AC 001 '), 'AC001');
    assert.equal(chaveDeBusca(null), '');
});
