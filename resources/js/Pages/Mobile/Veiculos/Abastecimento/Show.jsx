// resources/js/Pages/Mobile/Veiculos/Abastecimento/Show.jsx
// Detalhe de um abastecimento, no visual "Pátio": valores, leitura, consumo do
// trecho e CO₂ (os dois últimos vêm do servidor depois de sincronizar).
import { useContext, useEffect, useState } from 'react';
import { router, Link, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import { formatWallClock } from '@/utils/datetime';
import FotoEvidencia from '@/Components/Mobile/FotoEvidencia';
import { alertDialog } from '@/utils/dialogs';
import repo from '@/offline/repositories/abastecimentosRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { patio, Aviso, FaixaVeiculo, RodapeDeAcoes } from '@/Components/Mobile/Patio';
import { reais, litros } from '@/Components/Mobile/LinhaAbastecimento';
import { trechoDoAbastecimento, formatarCo2, formatarConsumo } from '@/offline/indicadoresCombustivel';

const br = (n) => Number(n || 0).toLocaleString('pt-BR');
// Preço de bomba costuma ter três casas (R$ 6,199).
const precoDoLitro = (v) => `R$ ${Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 3 })}`;

export default function AbastecimentoShow({ veiculoId, abastecimentoId }) {
    const parts = window.location.pathname.split('/');
    const id = veiculoId || parts[parts.indexOf('veiculos') + 1];
    const aId = abastecimentoId || parts[parts.indexOf('abastecimentos') + 1];
    const voltar = `/mobile/veiculos/${id}/abastecimentos`;

    const grants = useContext(GrantedModules);
    // As rotas de editar e excluir exigem a permissão de cada ação.
    const podeEditar = allows(grants, 'frota.abastecimentos', 'edit');
    const podeExcluir = allows(grants, 'frota.abastecimentos', 'delete');
    const [a, setA] = useState(null);
    const [veiculo, setVeiculo] = useState(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);

    useEffect(() => {
        (async () => { setA(await repo.find(aId)); })();
    }, [aId]);

    useEffect(() => {
        veiculosRepo.find(id).then((v) => setVeiculo(v?.veiculo || null)).catch(() => {});
    }, [id]);

    const handleDelete = async () => {
        setDeleting(true);
        try {
            await repo.remove(aId);
            router.visit(voltar);
        } catch (e) {
            await alertDialog({ title: 'Erro ao excluir', text: e.message, icon: 'error' });
            setDeleting(false);
        }
    };

    if (!a) {
        return (
            <MobileLayout header="Abastecimento" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                </div>
            </MobileLayout>
        );
    }

    const enviado = !a._sync_status || a._sync_status === 'synced';
    const porHora = a.unidade === 'hr' || (a.hr_atual != null && a.km_atual == null);
    const trecho = trechoDoAbastecimento(a);

    return (
        <MobileLayout header="Abastecimento" backUrl={voltar} hideBottomNav>
            <Head title="Abastecimento" />

            <FaixaVeiculo veiculo={veiculo}>
                <div>
                    <p className="font-patio-cond text-[44px] font-bold leading-none">
                        {litros(a.quantidade)} <span className="text-[22px] text-patio-claro">{a.combustivel || '—'}</span>
                    </p>
                    <p className="text-[14px] text-patio-claro mt-1">{formatWallClock(a.data)}</p>
                </div>
                <div className="grid grid-cols-2 gap-2.5">
                    <Destaque rotulo="Total" valor={reais(a.valor_total)} amarelo />
                    <Destaque rotulo="Preço do litro" valor={precoDoLitro(a.valor_do_litro)} />
                </div>
            </FaixaVeiculo>

            <div className="p-4 pb-16 space-y-3">
                {!enviado && (
                    <Aviso tipo="pendente">Ainda não foi enviado ao servidor. Consumo e CO₂ aparecem depois de sincronizar.</Aviso>
                )}

                <section className={`${patio.cartao} divide-y-2 divide-patio-painel`}>
                    <Linha rotulo="Posto / fornecedor" valor={a.fornecedor || '—'} />
                    {a.km_atual != null && <Linha rotulo="KM" valor={`${br(a.km_atual)} km`} />}
                    {a.hr_atual != null && <Linha rotulo="Horímetro" valor={`${br(a.hr_atual)} h`} />}
                    {Number(a.leitura_anterior) > 0 && (
                        <Linha rotulo="Leitura anterior" valor={`${br(a.leitura_anterior)} ${porHora ? 'h' : 'km'}`} />
                    )}
                    {trecho && (
                        <Linha
                            rotulo="Consumo do trecho"
                            valor={trecho.unidade === 'hr'
                                ? `${formatarConsumo(trecho.litros / trecho.horas)} L/h em ${br(trecho.horas)} h`
                                : `${formatarConsumo(trecho.km / trecho.litros)} km/L em ${br(trecho.km)} km`}
                        />
                    )}
                    <Carbono a={a} enviado={enviado} />
                </section>

                {a.observacao && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Observação</p>
                        <p className="text-[16px] whitespace-pre-line">{a.observacao}</p>
                    </section>
                )}

                {/* Comprovante: base64 local (pendente) ou URL do servidor */}
                {(a.arquivo_app_data_url || a.comprovante_url) && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Comprovante</p>
                        <FotoEvidencia src={a.arquivo_app_data_url || a.comprovante_url} alt="Foto do comprovante" />
                    </section>
                )}
            </div>

            {(podeEditar || podeExcluir) && <RodapeDeAcoes>
                {podeEditar && <Link href={`${voltar}/${aId}/editar`} className={`${patio.botaoSecundario} flex-1`}>
                    <i className="fa-solid fa-pen" aria-hidden="true" /> Editar
                </Link>}
                {!podeExcluir ? null : !confirmDelete ? (
                    <button type="button" onClick={() => setConfirmDelete(true)} className={`${patio.botaoPerigo} flex-1`}>
                        <i className="fa-solid fa-trash" aria-hidden="true" /> Excluir
                    </button>
                ) : (
                    <button
                        type="button"
                        onClick={handleDelete}
                        disabled={deleting}
                        className="flex-1 flex items-center justify-center gap-2 h-14 px-4 rounded-md border-2 border-red-700 bg-red-700 text-white font-patio-cond text-[20px] font-bold uppercase tracking-wide disabled:opacity-60"
                    >
                        {deleting ? 'Excluindo…' : 'Confirmar exclusão'}
                    </button>
                )}
            </RodapeDeAcoes>}
        </MobileLayout>
    );
}

function Destaque({ rotulo, valor, amarelo = false }) {
    return (
        <div className="bg-[#262624] rounded-md px-3 py-2.5 min-w-0">
            <p className="text-[12px] font-bold uppercase tracking-wider text-patio-claro">{rotulo}</p>
            <p className={`font-patio-cond text-[26px] font-bold leading-tight truncate ${amarelo ? 'text-patio-amarelo' : ''}`}>{valor}</p>
        </div>
    );
}

function Linha({ rotulo, valor }) {
    return (
        <div className="flex items-baseline justify-between gap-3 px-4 py-3">
            <span className="text-[14px] text-[#45453F]">{rotulo}</span>
            <span className="text-[16px] font-bold text-right">{valor}</span>
        </div>
    );
}

/** CO₂ deste abastecimento, ou por que ele não tem. */
function Carbono({ a, enviado }) {
    if (a.co2_status === 'nao_combustivel' || /^\s*arla\b/i.test(String(a.combustivel || ''))) {
        return <Linha rotulo="CO₂" valor="não entra (Arla 32)" />;
    }
    if (!enviado || a.co2_status === undefined) return null;
    if (a.co2_status !== 'calculado' || a.co2_fossil == null) {
        return <Linha rotulo="CO₂" valor="sem fator de emissão" />;
    }
    return (
        <div className="px-4 py-3 space-y-0.5">
            <div className="flex items-baseline justify-between gap-3">
                <span className="text-[14px] text-[#45453F]">Pegada de carbono</span>
                <span className="font-patio-cond text-[24px] font-bold bg-patio-amarelo px-2 rounded">{formatarCo2(a.co2_fossil)} CO₂</span>
            </div>
            {Number(a.co2_biogenico) > 0 && (
                <p className="text-[13px] text-patio-cinza text-right">mais {formatarCo2(a.co2_biogenico)} biogênico, fora da pegada</p>
            )}
        </div>
    );
}
