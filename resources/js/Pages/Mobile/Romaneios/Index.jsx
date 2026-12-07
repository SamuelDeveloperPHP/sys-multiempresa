import { confirmedReceipt, effectivePhase } from '@/offline/romaneioState';
import { useContext, useState } from 'react';
import { Head } from '@inertiajs/react';
import { useLiveQuery } from 'dexie-react-hooks';
import MobileLayout from '@/Layouts/MobileLayout';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import db from '@/offline/db';
import { downloadRomaneios, queueRomaneioAction } from '@/offline/repositories/romaneiosRepo';
import { Cargo, states } from '@/Pages/Admin/Frota/Romaneios/shared';

export default function Index() {
    const [selected,setSelected]=useState(null), [message,setMessage]=useState(''), [note,setNote]=useState('');
    const grants=useContext(GrantedModules), slug='frota.romaneios-recebimentos';
    const records=useLiveQuery(()=>db.romaneios.orderBy('id').reverse().toArray(),[],[]);
    const receipts=useLiveQuery(()=>db.romaneio_recebimentos.toArray(),[],[]);
    const actions=useLiveQuery(()=>db.romaneio_acoes.orderBy('created_at').toArray(),[],[]);
    const record=records.find(r=>r.id===selected);
    const local=receipts.find(r=>r.version_id===record?.id);
    const confirmed=confirmedReceipt(record,local);
    const phase=effectivePhase(record,local,actions);
    const act=async(action)=>{
        if(!record)return;
        if(action==='receber'&&!confirm('Confirmo que recebi e tomei ciência desta versão do romaneio. Isso não confirma a conferência física da carga.'))return;
        try { await queueRomaneioAction(record,action,note);setNote('');setMessage('Ação salva no aparelho, pendente de envio. Use “Enviar dados” para obter a confirmação do servidor.'); } catch(e){setMessage(e.message);}
    };
    const open=async(item)=>{
        setSelected(item.id);setMessage('');
        if(!actions.some(a=>a.version_id===item.id&&a.acao==='visualizar'&&a._sync_status!=='rejected')){
            try { await queueRomaneioAction(item,'visualizar'); } catch(e){setMessage(e.message);}
        }
    };
    return <MobileLayout header="Meus romaneios" backUrl="/mobile/veiculos"><Head title="Meus romaneios"/><div className="p-4 space-y-5 text-base text-[#17324d]">
        <div className="flex flex-wrap justify-between gap-3"><h2 className="text-xl font-semibold">Romaneios de carga</h2><button className="border rounded-lg bg-white px-4 py-3" onClick={()=>{setMessage('Atualização iniciada; você pode continuar consultando os dados locais.');downloadRomaneios().then(()=>setMessage('Romaneios atualizados.')).catch(e=>setMessage(e.message));}}>Atualizar romaneios</button></div>
        <p className="text-sm text-slate-600">Dados consultados do aparelho. Sem rede, alterações e cancelamentos ainda podem não estar atualizados. Recebimento só é confirmado após a sincronização.</p>
        {message&&<p role="status" className="bg-blue-50 border rounded-lg p-4">{message}</p>}
        {!record?<div className="space-y-3">{records.map(item=><button key={item.id} onClick={()=>open(item)} className="w-full text-left rounded-lg border bg-white p-4"><strong className="block">{item.numero} · versão {item.version}</strong><span className="block mt-2">{item.snapshot.veiculo.prefixo} · {item.snapshot.destinatario}</span><span className="block mt-2 text-sm">{states[item.status]}{!item.current?' · Versão histórica':''}</span></button>)}{!records.length&&<p className="bg-white border rounded-lg p-5">Nenhum romaneio disponível neste aparelho. Conecte-se e toque em Atualizar romaneios.</p>}</div>:<article className="space-y-5"><button className="text-[#1554be] underline" onClick={()=>setSelected(null)}>← Voltar à lista</button><h2 className="text-xl font-semibold">{record.numero} · versão {record.version}</h2><p className="font-semibold">{states[phase]}{!record.current?' · Versão histórica':''}</p><Cargo snapshot={record.snapshot}/><p className="break-all text-xs text-slate-600">SHA-256: {record.hash}</p><a href={`/mobile/romaneios/${record.id}/pdf`} target="_blank" rel="noreferrer" className="inline-block underline text-[#1554be]">Imprimir PDF (online)</a>
            {confirmed?<p className="bg-emerald-50 border rounded-lg p-4">Recebimento confirmado pelo servidor em {new Date(confirmed.recebido_em).toLocaleString('pt-BR')}.</p>:local?<p role="status" className={`border rounded-lg p-4 ${local._sync_status==='rejected'?'bg-red-50':'bg-amber-50'}`}>{local._sync_status==='rejected'?'Confirmação rejeitada. Atualize a versão e consulte a triagem de sincronização.':'Confirmação de recebimento pendente de envio.'}</p>:record.current&&phase==='disponibilizado'&&allows(grants,slug,'create')&&<button className="w-full rounded-lg bg-[#1554be] text-white px-4 py-4 font-semibold" onClick={()=>act('receber')}>Confirmar recebimento do romaneio</button>}
            {record.current&&confirmed&&allows(grants,slug,'edit')&&<section className="space-y-3"><p>As ações abaixo só mudam o estado operacional após confirmação do servidor.</p>{phase==='recebido'&&<button className="border rounded-lg bg-white px-4 py-3" onClick={()=>act('iniciar')}>Iniciar execução</button>}{phase==='em_execucao'&&<><label className="block">Resultado da conferência / ressalvas<textarea maxLength={2000} className="block w-full border rounded-lg p-3 mt-2" value={note} onChange={e=>setNote(e.target.value)}/></label><button className="border rounded-lg bg-white px-4 py-3" onClick={()=>act('conferir')}>Registrar conferência</button><button className="border rounded-lg bg-white px-4 py-3" onClick={()=>act('concluir')}>Concluir execução</button></>}</section>}
            <p className="text-sm text-slate-600">Abrir esta tela ou o PDF não confirma recebimento, conferência física nem entrega ao destinatário.</p>
        </article>}
    </div></MobileLayout>;
}
