import { Head, Link, useForm, usePoll } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import Layout from '@/Layouts/FleetRecordsLayout';
import { Cargo, states } from './shared';
import { situacaoDoAceite, rotuloDoEvento, eventoDoMotorista, haQuantoTempo, dataHora } from './acompanhamento';

// Enquanto o romaneio está com o motorista, a tela se atualiza sozinha.
const ACOMPANHAR = ['aprovado', 'disponibilizado', 'recebido', 'em_execucao'];
const INTERVALO_MS = 30000;

/** Quadro do aceite da versão atual: o escritório vê de relance se o motorista já aceitou. */
function AceiteDaVersao({ versao, entrega, pessoas, outbox }) {
    const s = situacaoDoAceite(versao, entrega);
    const motorista = pessoas[s.motoristaId] || versao.snapshot?.motorista_nome || 'o motorista';
    const disponibilizado = s.disponibilizadoEm && `Disponibilizado em ${dataHora(s.disponibilizadoEm)}`;
    const aberto = s.abertoEm && `aberto em ${dataHora(s.abertoEm)}`;
    if (s.tipo === 'aceito') {
        return <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-4 text-emerald-900">
            <p className="text-lg font-semibold">Aceito por {motorista} em {dataHora(s.aceitoEm)}</p>
            <p className="text-sm mt-1">{[disponibilizado, aberto].filter(Boolean).join(' · ')}</p>
        </div>;
    }
    if (s.tipo === 'nao_entregue') {
        const problema = outbox.find(o => ['failed', 'obsolete'].includes(o.status));
        return <div className="rounded-lg border p-4"><p className="font-semibold">Ainda não chegou ao motorista.</p>
            <p className="text-sm text-[#5e7594] mt-1">{problema ? 'Veja o aviso de entrega abaixo.' : 'A entrega ao app do motorista é feita automaticamente em até 1 minuto após a aprovação.'}</p></div>;
    }
    return <div className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-900">
        <p className="text-lg font-semibold">Aguardando o aceite de {motorista}</p>
        <p className="text-sm mt-1">{s.tipo === 'aguardando'
            ? `Aberto pelo motorista em ${dataHora(s.abertoEm)}, ainda sem aceite. ${disponibilizado} (${haQuantoTempo(s.disponibilizadoEm)}).`
            : `${disponibilizado} (${haQuantoTempo(s.disponibilizadoEm)}). O motorista ainda não abriu o romaneio.`}</p>
    </div>;
}

export default function Show({record, approval, canApprove, canEdit, canCancel, delivery, outbox, pessoas = {}}) {
    const editable = ['rascunho','devolvido'].includes(record.status);
    const [selected,setSelected] = useState(editable ? 'draft' : record.versoes[0]?.id);
    useEffect(()=>setSelected(editable ? 'draft' : record.versoes[0]?.id),[record.current_version,record.status]);
    const form=useForm({lock_version:record.lock_version,motivo:''});
    const version=selected==='draft'?null:record.versoes.find(v=>v.id===selected)||record.versoes[0];
    const base=approval?'admin.frota.romaneios-aprovacoes':'admin.frota.romaneios';
    const acompanhar = ACOMPANHAR.includes(record.status);
    const [atualizadoEm, setAtualizadoEm] = useState(() => new Date());
    const poll = usePoll(INTERVALO_MS, { only: ['record', 'delivery', 'outbox', 'pessoas'], onSuccess: () => setAtualizadoEm(new Date()) }, { autoStart: false });
    useEffect(() => { if (acompanhar) poll.start(); else poll.stop(); return () => poll.stop(); }, [acompanhar]);
    const atual = record.versoes.find(v => v.version === record.current_version);
    const anteriores = record.versoes.filter(v => v !== atual);
    const action=(acao)=> { if(!confirm(`Registrar a ação “${acao}” nesta versão?`))return; form.transform(data=>({...data,lock_version:record.lock_version,version_id:version?.id,version_hash:version?.hash}));form.post(route(acao==='cancelar'?'admin.frota.romaneios.cancel':['aprovar','devolver'].includes(acao)?'admin.frota.romaneios-aprovacoes.action':'admin.frota.romaneios.action',{romaneio:record.id,acao}),{preserveScroll:true}); };
    return <Layout header="Detalhes do romaneio"><Head title={record.numero}/><div className="p-4 sm:p-6 max-w-6xl mx-auto space-y-6"><Link href={route(base+'.index')} className="text-[#1554be]">← Romaneios</Link><header><h1>{record.numero}</h1><p className="mt-2 font-semibold">{states[record.status]}</p><p className="text-[#5e7594]">Aceite do documento pelo motorista, conferência da carga e entrega são registros distintos.</p></header>
        <section className="bg-white border rounded-lg p-5 space-y-4"><div className="flex flex-wrap gap-3 items-center"><label>Versão <select value={selected||''} onChange={e=>setSelected(e.target.value==='draft'?'draft':Number(e.target.value))} className="border rounded p-2">{editable&&<option value="draft">Rascunho atual</option>}{record.versoes.map(v=><option key={v.id} value={v.id}>Versão {v.version}</option>)}</select></label>{version&&<a href={route(base+'.pdf',version.id)} className="text-[#1554be] underline" target="_blank" rel="noreferrer">Imprimir PDF desta versão</a>}</div><Cargo snapshot={version?.snapshot||record.rascunho}/>{version&&<p className="text-sm break-all text-[#5e7594]">SHA-256: {version.hash}</p>}</section>
        <section className="bg-white border rounded-lg p-5 space-y-4"><h2>Ações</h2><label className="block">Motivo / justificativa<textarea maxLength={2000} className="mt-1 block w-full border rounded p-3" value={form.data.motivo} onChange={e=>form.setData('motivo',e.target.value)}/></label><div className="flex gap-3 flex-wrap">{canEdit&&['rascunho','devolvido'].includes(record.status)&&<><Link className="border rounded px-4 py-3" href={route('admin.frota.romaneios.edit',record.id)}>Editar rascunho</Link><button disabled={form.processing} className="fr-primary" onClick={()=>action('submeter')}>Submeter para aprovação</button></>}{canEdit&&['em_aprovacao','aprovado','disponibilizado','recebido'].includes(record.status)&&<button disabled={form.processing} className="border rounded px-4 py-3" onClick={()=>action('revisar')}>Criar nova revisão</button>}{canApprove&&record.status==='em_aprovacao'&&version?.version===record.current_version&&<><button disabled={form.processing} className="fr-primary" onClick={()=>action('aprovar')}>Aprovar versão atual</button><button disabled={form.processing} className="border rounded px-4 py-3" onClick={()=>action('devolver')}>Devolver para correção</button></>}{canCancel&&!['cancelado','concluido'].includes(record.status)&&<button disabled={form.processing} className="text-red-700 border rounded px-4 py-3" onClick={()=>action('cancelar')}>Cancelar romaneio</button>}</div></section>
        <section className="bg-white border rounded-lg p-5 space-y-3">
            <h2>Aceite do motorista</h2>
            {atual ? <AceiteDaVersao versao={atual} entrega={delivery.find(d => Number(d.version_id) === atual.id)} pessoas={pessoas} outbox={outbox} /> : <p>Ainda não há versão aprovada para o motorista.</p>}
            {anteriores.map(v => { const s = situacaoDoAceite(v, delivery.find(d => Number(d.version_id) === v.id)); return s.tipo === 'nao_entregue' ? null : <p key={v.id} className="text-sm text-[#5e7594]">Versão {v.version} (anterior): {s.tipo === 'aceito' ? `aceita em ${dataHora(s.aceitoEm)}` : s.tipo === 'aguardando' ? `aberta em ${dataHora(s.abertoEm)}, sem aceite` : 'disponibilizada, não aberta'}.</p>; })}
            {outbox.filter(o=>['pending','failed','obsolete'].includes(o.status)).map(o=><p key={o.id} className="text-amber-900">Entrega {o.status==='failed'?'com falha, requer reprocessamento':o.status==='obsolete'?'obsoleta: crie uma nova revisão':'pendente'} · {o.attempts} tentativa(s).</p>)}
            {acompanhar && <p className="text-sm text-[#5e7594]">Esta tela se atualiza sozinha a cada 30 segundos · última atualização às {atualizadoEm.toLocaleTimeString('pt-BR')}.</p>}
        </section>
        <section className="bg-white border rounded-lg p-5"><h2>Histórico de atividades</h2><ol className="divide-y mt-3">{record.eventos.map(e=><li key={e.id} className="py-3">
            <p className={eventoDoMotorista(e.tipo) ? 'font-semibold text-emerald-800' : ''}>{rotuloDoEvento(e.tipo)}</p>
            <p className="text-sm text-[#5e7594]">{[`versão ${e.version}`, dataHora(e.created_at), e.user_id ? `por ${pessoas[e.user_id] || `usuário #${e.user_id}`}` : 'automático'].join(' · ')}</p>
            {e.motivo&&<p className="mt-1">{e.motivo}</p>}
        </li>)}</ol></section>
    </div></Layout>;
}
