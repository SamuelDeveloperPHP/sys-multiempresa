import test from 'node:test';
import assert from 'node:assert/strict';
import { respostasDoChecklist, resumoDoChecklist } from '../../resources/js/offline/resumoChecklist.js';

test('conta conformes, não conformes e não conformidades sem descrição', () => {
    const r = resumoDoChecklist({
        respostas: [
            { item_id: 1, ok: true },
            { item_id: 2, ok: false, obs: 'Lanterna traseira queimada' },
            { item_id: 3, ok: false, obs: '   ' },
            { item_id: 4, ok: null },
        ],
    });
    assert.equal(r.total, 4);
    assert.equal(r.conformes, 1);
    assert.equal(r.naoConformes, 2);
    assert.equal(r.semResposta, 1);
    assert.equal(r.semDescricao, 1);
});

test('respostas em texto JSON (cache antigo) são lidas; texto quebrado vira lista vazia', () => {
    assert.equal(respostasDoChecklist({ respostas: '[{"item_id":1,"ok":true}]' }).length, 1);
    assert.deepEqual(respostasDoChecklist({ respostas: '{quebrado' }), []);
    assert.deepEqual(respostasDoChecklist({ respostas: '{"ok":true}' }), []);
    assert.deepEqual(respostasDoChecklist({}), []);
    assert.equal(resumoDoChecklist(null).total, 0);
});
