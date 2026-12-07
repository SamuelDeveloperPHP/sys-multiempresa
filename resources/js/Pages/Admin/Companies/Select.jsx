import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function Select({ companies = [], currentCompanyId, currentBranchId }) {
    const { flash = {} } = usePage().props;
    const [selectedId, setSelectedId] = useState(companies.some(company=>company.id===currentCompanyId) ? currentCompanyId : companies[0]?.id);
    const { post, transform, processing, errors } = useForm({});
    const selected = companies.find(company => company.id === selectedId);
    const choose = (branchId = null) => {
        transform(() => ({ company_id: selected.id, obra_id: branchId }));
        post(route('companies.set'));
    };
    return <main className="min-h-screen bg-[#f4f7fc] px-4 py-8 sm:py-12 text-base text-[#17324d]">
        <Head title="Selecionar empresa e filial" />
        <div className="max-w-5xl mx-auto space-y-6">
            <Link href={route('dashboard')} className="text-[#1554be] underline">← Voltar ao painel</Link>
            <header><p className="font-semibold text-[#1554be]">Gestão de Frotas</p><h1 className="mt-2 text-3xl sm:text-4xl font-bold">Empresa e filial</h1><p className="mt-3 leading-7 text-[#526984]">Escolha a empresa para continuar. Selecionar uma filial é opcional.</p></header>
            {(flash.message || flash.success) && <p role="status" className="border border-emerald-200 rounded-lg bg-emerald-50 p-4">{flash.message || flash.success}</p>}
            {!!Object.keys(errors).length && <div role="alert" className="border border-red-200 rounded-lg bg-red-50 p-4">{Object.values(errors).map((error,i)=><p key={i}>{error}</p>)}</div>}
            {companies.length ? <>
                <section aria-labelledby="company-title" className="bg-white border border-[#dce6f4] rounded-xl p-5 sm:p-6">
                    <h2 id="company-title" className="text-xl font-semibold">1. Empresa</h2>
                    <div className="mt-4 grid sm:grid-cols-2 gap-3">{companies.map(company => <button key={company.id} type="button" aria-pressed={company.id === selectedId} disabled={processing} onClick={()=>setSelectedId(company.id)} className={`text-left rounded-lg border p-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 ${company.id === selectedId ? 'border-blue-600 bg-blue-50' : 'border-[#dce6f4] bg-white'}`}>
                        <strong className="block text-lg">{company.nome_fantasia || company.name}</strong><span className="block mt-1 text-[#526984]">CNPJ: {company.cnpj || 'Não informado'}</span>
                    </button>)}</div>
                </section>
                {selected && <section aria-labelledby="branch-title" className="bg-white border border-[#dce6f4] rounded-xl p-5 sm:p-6 space-y-5">
                    <div><h2 id="branch-title" className="text-xl font-semibold">2. Como deseja acessar {selected.nome_fantasia || selected.name}?</h2><p className="text-[#526984] mt-2 leading-7">A empresa pode operar sem filiais. Ao selecionar uma filial, a dashboard, as consultas e as gravações ficam restritas a ela. Na empresa, você terá a visão geral com suas filiais.</p></div>
                    <button type="button" disabled={processing} onClick={()=>choose()} className="w-full sm:w-auto rounded-lg bg-[#1554be] text-white font-semibold px-5 py-3 disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600">{processing ? 'Selecionando…' : 'Continuar na empresa, sem selecionar filial'}</button>
                    <div className="border-t pt-5"><h3 className="font-semibold text-lg">{selected.can_inspect_branches ? 'Filiais cadastradas' : 'Filiais vinculadas ao seu usuário'}</h3>
                        {!selected.obras.length ? <p className="mt-3 text-[#526984] leading-7">{!selected.has_branches ? 'Esta empresa não possui filiais cadastradas. Continue diretamente na empresa.' : 'Você não possui filiais vinculadas nesta empresa. Isso não impede o acesso à empresa; para operar em uma filial, solicite o vínculo ao responsável.'}</p> : <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4">{selected.obras.map(branch => <article key={branch.id} className="border border-[#dce6f4] rounded-lg p-4 flex flex-col items-start gap-3">
                            <div><h4 className="font-semibold">{branch.nome_fantasia}</h4><p className="text-[#526984] mt-1">Código: {branch.codigo_obra || 'Não informado'}</p></div>
                            <p className={branch.can_select ? 'text-emerald-800' : 'text-amber-800'}>{branch.can_select ? (selected.id === currentCompanyId && branch.id === currentBranchId ? 'Filial selecionada' : 'Disponível para seleção') : 'Sem vínculo de acesso'}</p>
                            <button type="button" disabled={processing || !branch.can_select} onClick={()=>choose(branch.id)} className="mt-auto border border-[#1554be] text-[#1554be] rounded-lg px-4 py-2 disabled:border-slate-200 disabled:text-slate-500 disabled:cursor-not-allowed focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600">Selecionar filial</button>
                        </article>)}</div>}
                        {selected.obras.some(branch=>!branch.can_select) && <p className="mt-4 bg-amber-50 border border-amber-200 rounded-lg p-4 leading-7">As filiais sem vínculo aparecem para consulta do cadastro. Trocar de empresa não concede acesso a essas unidades. O responsável deve configurar os vínculos em Empresas → Filiais.</p>}
                    </div>
                </section>}
            </> : <section className="bg-white border rounded-xl p-6"><h2 className="text-xl font-semibold">Nenhuma empresa disponível</h2><p className="mt-3 text-[#526984]">Seu usuário não possui uma empresa ativa vinculada. Solicite ao responsável a configuração do acesso.</p></section>}
        </div>
    </main>;
}
