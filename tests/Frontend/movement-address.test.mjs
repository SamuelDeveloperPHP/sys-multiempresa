import test from 'node:test';
import assert from 'node:assert/strict';
import { addressPoint, addressText, emptyAddress, addressPairKey } from '../../resources/js/Pages/Admin/Frota/Locacoes/movement-address.js';

test('pontos não preenchidos ou fora dos limites não viram coordenadas zero fictícias', () => {
    assert.equal(addressPoint(emptyAddress()), null);
    assert.equal(addressPoint({latitude: -23, longitude: ''}), null);
    assert.equal(addressPoint({latitude: 91, longitude: -46}), null);
    assert.deepEqual(addressPoint({latitude: '0', longitude: '0'}), [0, 0]);
    assert.deepEqual(addressPoint({latitude: '-23.55', longitude: '-46.63'}), [-23.55, -46.63]);
});

test('endereço exibe imóvel e número sem completar dados históricos inexistentes', () => {
    assert.equal(addressText(null), 'Endereço não informado');
    assert.equal(addressText({logradouro: 'Rua Fictícia', numero: '12', complemento: 'Casa 2', cidade: 'Cidade Exemplo', uf: 'SP'}), 'Rua Fictícia, 12, Casa 2, Cidade Exemplo, SP');
});

test('mudar a ordem ou os dados dos pontos invalida a chave da prévia', () => {
    const a = {latitude: -23, longitude: -46}, b = {latitude: -24, longitude: -47};
    assert.notEqual(addressPairKey(a, b), addressPairKey(b, a));
    assert.notEqual(addressPairKey(a, b), addressPairKey({...a, numero: '2'}, b));
});
