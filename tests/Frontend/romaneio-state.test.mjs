import test from 'node:test';
import assert from 'node:assert/strict';
import { confirmedReceipt, effectivePhase } from '../../resources/js/offline/romaneioState.js';
test('confirmação local pendente ou rejeitada nunca é recibo do servidor',()=>{
    assert.equal(confirmedReceipt({}, {_sync_status:'pending_create'}), null);
    assert.equal(confirmedReceipt({}, {_sync_status:'rejected', recebido_em:'2026-11-29'}), null);
    assert.equal(confirmedReceipt({}, {_sync_status:'synced', recebido_em:'2026-11-29'})._sync_status, 'synced');
});
test('catálogo atualizado vence ações antigas e cancelamento não é revertido pelo cache',()=>{
    const record={id:1,current:true,status:'cancelado',as_of:'2026-11-29T10:00:00Z'};
    const action={version_id:1,_sync_status:'synced',server_status:'em_execucao',confirmed_at:'2026-11-29T09:00:00Z'};
    assert.equal(effectivePhase(record,null,[action]),'cancelado');
    assert.equal(effectivePhase({...record,current:false},null,[{...action,confirmed_at:'2026-11-29T11:00:00Z'}]),'cancelado');
});
test('somente resposta confirmada mais recente avança a fase local',()=>{
    const record={id:1,current:true,status:'disponibilizado',as_of:'2026-11-29T10:00:00Z'};
    assert.equal(effectivePhase(record,{_sync_status:'pending_create',server_status:'recebido'},[]),'disponibilizado');
    assert.equal(effectivePhase(record,{_sync_status:'synced',server_status:'recebido',recebido_em:'2026-11-29T11:00:00Z'},[]),'recebido');
});
test('revisão do servidor ordena ações ocorridas no mesmo segundo',()=>{
    const record={id:1,current:true,status:'disponibilizado',revision:4,as_of:'2026-11-29T10:00:00Z'};
    const receipt={_sync_status:'synced',server_status:'recebido',server_revision:5,recebido_em:record.as_of};
    assert.equal(effectivePhase(record,receipt,[]),'recebido');
    assert.equal(effectivePhase({...record,status:'em_execucao',revision:6},receipt,[]),'em_execucao');
});
