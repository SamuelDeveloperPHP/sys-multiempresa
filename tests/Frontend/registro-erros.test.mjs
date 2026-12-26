import test from 'node:test';
import assert from 'node:assert/strict';
import { CHAVE, criarRegistro, deveIgnorar, novoId, prepararErro } from '../../resources/js/utils/registroErros.js';

function memoria() {
    const dados = new Map();
    return { getItem: (k) => dados.get(k) ?? null, setItem: (k, v) => dados.set(k, v), removeItem: (k) => dados.delete(k) };
}

function montar(extra = {}) {
    const estado = { agora: 1_000_000, enviados: [], contexto: { componente: 'Mobile/Veiculos', caminho: '/mobile/veiculos/7?x=1', usuario: 3, empresa: 2, online: true } };
    const armazenamento = memoria();
    const registro = criarRegistro({
        armazenamento, contexto: () => estado.contexto, relogio: () => estado.agora,
        enviar: async (lote) => { estado.enviados.push(lote); }, ...extra,
    });
    return { registro, estado, armazenamento };
}

test('o erro leva tela sem parâmetros, usuário, empresa e se havia rede', () => {
    const item = prepararErro(new TypeError('x is undefined'), { caminho: '/admin/frota/9?cpf=123#a', usuario: 1, empresa: 2, online: false });
    assert.equal(item.origem, 'painel');
    assert.equal(item.tipo, 'TypeError');
    assert.equal(item.tela, '/admin/frota/9');
    assert.equal(item.sem_rede, true);
    assert.match(item.id, /^[0-9a-f-]{36}$/);
    assert.match(novoId(), /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/);
});

test('ruído do navegador, falta de rede e resposta do servidor não viram erro', () => {
    for (const m of ['ResizeObserver loop limit exceeded', 'Script error.', 'Failed to fetch', 'Network Error', 'Request failed with status code 500', 'The operation was aborted.']) {
        assert.equal(deveIgnorar(m), true, m);
    }
    assert.equal(deveIgnorar('x', 'at chrome-extension://abc/a.js'), true);
    const pedaco = 'Failed to fetch dynamically imported module: https://a/b.js';
    assert.equal(deveIgnorar(pedaco, '', { online: false }), true);
    assert.equal(deveIgnorar(pedaco), false);
    assert.equal(deveIgnorar("Cannot read properties of undefined (reading 'id')"), false);
});

test('o mesmo erro em série conta uma vez por minuto e a fila tem limite', () => {
    const { registro, estado } = montar();
    assert.equal(registro.registrar(new Error('a')), true);
    assert.equal(registro.registrar(new Error('a')), false);
    estado.agora += 60_000;
    assert.equal(registro.registrar(new Error('a')), true);
    for (let i = 0; i < 50; i++) registro.registrar(new Error(`e${i}`));
    assert.equal(registro.pendentes().length, 30);
    assert.equal(registro.pendentes().at(-1).mensagem, 'e49');
});

test('sem rede o erro espera; com rede sai em lote e não se repete', async () => {
    let rede = false;
    const { registro, estado } = montar({ podeEnviar: () => rede });
    for (let i = 0; i < 25; i++) registro.registrar(new Error(`e${i}`));
    assert.equal(await registro.descarregar(), 0);
    assert.equal(registro.pendentes().length, 25);
    rede = true;
    assert.equal(await registro.descarregar(), 20);
    assert.equal(await registro.descarregar(), 5);
    assert.equal(await registro.descarregar(), 0);
    assert.deepEqual(estado.enviados.map((l) => l.length), [20, 5]);
});

test('falha de envio mantém a fila; recusa definitiva descarta', async () => {
    for (const [falha, restam] of [[new Error('Network Error'), 1], [{ response: { status: 419 } }, 1], [{ response: { status: 503 } }, 1], [{ response: { status: 422 } }, 0]]) {
        const { registro } = montar({ enviar: async () => { throw falha; } });
        registro.registrar(new Error('a'));
        await registro.descarregar();
        assert.equal(registro.pendentes().length, restam);
    }
});

test('erro novo durante o envio não se perde, e dois envios juntos viram um', async () => {
    let soltar;
    let chamadas = 0;
    const { registro } = montar({ enviar: () => { chamadas++; return new Promise((r) => { soltar = r; }); } });
    registro.registrar(new Error('primeiro'));
    const a = registro.descarregar();
    const b = registro.descarregar();
    registro.registrar(new Error('segundo'));
    soltar();
    await Promise.all([a, b]);
    assert.equal(chamadas, 1);
    assert.deepEqual(registro.pendentes().map((i) => i.mensagem), ['segundo']);
});

test('sem login não envia, e armazenamento estragado ou bloqueado não derruba nada', async () => {
    const { registro, estado, armazenamento } = montar();
    armazenamento.setItem(CHAVE, '{quebrado');
    assert.equal(registro.registrar(new Error('a')), true);
    estado.contexto = { ...estado.contexto, usuario: null };
    assert.equal(await registro.descarregar(), 0);

    const bloqueado = montar({ armazenamento: { getItem() { throw new Error('x'); }, setItem() { throw new Error('x'); }, removeItem() {} } });
    assert.doesNotThrow(() => bloqueado.registro.registrar(null));
    assert.equal(await bloqueado.registro.descarregar(), 0);
});
