import test from 'node:test';
import assert from 'node:assert/strict';
import { createCipheriv, randomBytes } from 'node:crypto';
import { abrirArquivo, ehProtegido, importarChave } from '../../resources/js/Components/Frota/arquivo3d.js';

const buffer = (b) => b.buffer.slice(b.byteOffset, b.byteOffset + b.byteLength);
const glb = Buffer.from('glTF conteudo do modelo');

// O mesmo formato de BibliotecaModelos3D::cifrar.
function proteger(conteudo, chave, versao = 1) {
    const iv = randomBytes(12);
    const c = createCipheriv('aes-256-gcm', chave, iv);
    const dados = Buffer.concat([c.update(conteudo), c.final()]);
    return buffer(Buffer.concat([Buffer.from('SM3D'), Buffer.from([versao]), iv, dados, c.getAuthTag()]));
}

test('modelo comum passa direto, sem pedir chave', async () => {
    const arquivo = buffer(glb);
    assert.equal(ehProtegido(arquivo), false);
    assert.equal(ehProtegido(new ArrayBuffer(0)), false);
    assert.equal(await abrirArquivo(arquivo, null), arquivo);
});

test('modelo protegido abre com a chave guardada no aparelho, que não pode ser lida de volta', async () => {
    const chave = randomBytes(32);
    const k = await importarChave(chave.toString('base64'));
    assert.deepEqual(Buffer.from(await abrirArquivo(proteger(glb, chave), k)), glb);
    assert.equal(k.extractable, false);
    await assert.rejects(crypto.subtle.exportKey('raw', k));
});

test('modelo protegido busca a chave no endereço, sem cache', async (t) => {
    const chave = randomBytes(32);
    const pedidos = [];
    t.mock.method(globalThis, 'fetch', async (url, opcoes) => {
        pedidos.push([url, opcoes.cache]);
        return Response.json({ chave: chave.toString('base64') });
    });
    assert.deepEqual(Buffer.from(await abrirArquivo(proteger(glb, chave), '/m/1/chave')), glb);
    assert.deepEqual(pedidos, [['/m/1/chave', 'no-store']]);

    globalThis.fetch.mock.mockImplementation(async () => new Response('', { status: 403 }));
    await assert.rejects(abrirArquivo(proteger(glb, chave), '/m/1/chave'), /não foi liberada \(403\)/);
});

test('sem chave, com a chave errada, alterado ou de versão desconhecida, não abre', async () => {
    const chave = randomBytes(32);
    const arquivo = proteger(glb, chave);
    const certa = await importarChave(chave.toString('base64'));
    await assert.rejects(abrirArquivo(arquivo, null), /Falta a chave/);
    await assert.rejects(abrirArquivo(arquivo, await importarChave(randomBytes(32).toString('base64'))));
    await assert.rejects(abrirArquivo(proteger(glb, chave, 2), certa), /desconhecido/);
    new Uint8Array(arquivo)[20] ^= 1;
    await assert.rejects(abrirArquivo(arquivo, certa));
});
