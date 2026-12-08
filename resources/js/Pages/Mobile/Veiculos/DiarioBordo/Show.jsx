// resources/js/Pages/Mobile/Veiculos/DiarioBordo/Show.jsx
// Detalhe de um diário de bordo, no visual "Pátio": quanto rodou, quanto tempo,
// a atividade e as fotos. Aberto, a ação principal é fechar.
import { useContext, useEffect, useState } from 'react';
import { router, Link, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import { formatWallClock, formatMinutos, nowLocalTimestamp } from '@/utils/datetime';
import { alertDialog } from '@/utils/dialogs';
import FotoEvidencia from '@/Components/Mobile/FotoEvidencia';
import repo from '@/offline/repositories/diarioBordoRepo';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import { GrantedModules } from '@/offline/MobileContext';
import { allows } from '@/offline/modulePermissions';
import { patio, Aviso, FaixaVeiculo, RodapeDeAcoes, Destaque, LinhaDeDetalhe } from '@/Components/Mobile/Patio';
import { SeloAberto } from '@/Components/Mobile/LinhaDiario';
import { resumoDoDiario, minutosEntre } from '@/offline/resumoDiario';

const br = (n) => Number(n || 0).toLocaleString('pt-BR');
// "08/12/2026, 07:30:00" -> "08/12/2026 07:30"
const quando = (v) => (v ? formatWallClock(v).replace(',', '').slice(0, 16) : '—');

/** "08/12/2026 07:30 → 17:45" no mesmo dia; data completa nas duas pontas se virou o dia. */
function periodo(inicio, fim) {
    const a = quando(inicio);
    if (!fim) return a;
    const b = quando(fim);
    return `${a} → ${a.slice(0, 10) === b.slice(0, 10) ? b.slice(11) : b}`;
}

export default function DiarioBordoShow({ veiculoId, diarioId }) {
    const parts = window.location.pathname.split('/');
    const id = veiculoId || parts[parts.indexOf('veiculos') + 1];
    const dId = diarioId || parts[parts.indexOf('diario-bordo') + 1];
    const voltar = `/mobile/veiculos/${id}/diario-bordo`;

    const grants = useContext(GrantedModules);
    // Fechar é uma edição do registro; editar e excluir exigem a permissão de cada ação.
    const podeEditar = allows(grants, 'frota.diario', 'edit');
    const podeExcluir = allows(grants, 'frota.diario', 'delete');
    const [d, setD] = useState(null);
    const [veiculo, setVeiculo] = useState(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [deleting, setDeleting] = useState(false);

    useEffect(() => { (async () => { setD(await repo.find(dId)); })(); }, [dId]);

    useEffect(() => {
        veiculosRepo.find(id).then((v) => setVeiculo(v?.veiculo || null)).catch(() => {});
    }, [id]);

    const handleDelete = async () => {
        setDeleting(true);
        try {
            await repo.remove(dId);
            router.visit(voltar);
        } catch (e) {
            await alertDialog({ title: 'Erro ao excluir', text: e.message, icon: 'error' });
            setDeleting(false);
        }
    };

    if (!d) {
        return (
            <MobileLayout header="Diário de bordo" backUrl={voltar} hideBottomNav>
                <div className="p-10 text-center text-patio-cinza">
                    <i className="fa-solid fa-spinner fa-spin text-3xl" aria-hidden="true" />
                </div>
            </MobileLayout>
        );
    }

    const isMaquina = veiculo ? (veiculo.tipo == 4 || veiculo.tipo_hr == 1) : null;
    const r = resumoDoDiario(d, { porHora: isMaquina });
    const enviado = !d._sync_status || d._sync_status === 'synced';
    const abertoHa = r.aberto ? minutosEntre(r.inicio, nowLocalTimestamp()) : null;
    const podeFechar = r.aberto && podeEditar;
    const leitura = r.unidade === 'h' ? 'Horímetro' : 'KM';
    const temAcoes = podeEditar || podeExcluir;

    return (
        <MobileLayout header="Diário de bordo" backUrl={voltar} hideBottomNav>
            <Head title="Diário de bordo" />

            <FaixaVeiculo veiculo={veiculo}>
                <div className="flex items-center gap-3 flex-wrap">
                    {r.aberto
                        ? <SeloAberto />
                        : <span className="font-patio-cond text-[20px] font-bold uppercase text-patio-claro">Fechado</span>}
                    <p className="text-[14px] text-patio-claro">{periodo(r.inicio, r.aberto ? null : r.fim)}</p>
                </div>
                <div className="grid grid-cols-2 gap-2.5">
                    {r.aberto ? (
                        <>
                            <Destaque rotulo={`${leitura} inicial`} valor={r.inicial ? `${br(r.inicial)} ${r.unidade}` : '—'} />
                            <Destaque rotulo="Aberto há" valor={abertoHa !== null ? formatMinutos(abertoHa) : '—'} amarelo />
                        </>
                    ) : (
                        <>
                            <Destaque rotulo={r.unidade === 'h' ? 'Trabalhou' : 'Rodou'} valor={r.percorrido !== null ? `${br(r.percorrido)} ${r.unidade}` : '—'} amarelo />
                            <Destaque rotulo="Tempo" valor={r.minutos ? formatMinutos(r.minutos) : '—'} />
                        </>
                    )}
                </div>
            </FaixaVeiculo>

            {/* Com "Fechar" e mais ações o rodapé tem duas linhas: mais folga embaixo. */}
            <div className={`p-4 space-y-3 ${podeFechar && (podeEditar || podeExcluir) ? 'pb-16' : ''}`}>
                {!enviado && <Aviso tipo="pendente">Ainda não foi enviado ao servidor.</Aviso>}

                <section className={`${patio.cartao} divide-y-2 divide-patio-painel`}>
                    {d.responsavel && <LinhaDeDetalhe rotulo="Responsável" valor={d.responsavel} />}
                    <LinhaDeDetalhe rotulo="Início" valor={quando(r.inicio)} />
                    {!r.aberto && <LinhaDeDetalhe rotulo="Fim" valor={quando(r.fim)} />}
                    {(d.km_inicial != null || d.km_final != null) && (
                        <LinhaDeDetalhe rotulo="KM" valor={`${d.km_inicial != null ? br(d.km_inicial) : '—'} → ${d.km_final != null ? br(d.km_final) : '—'}`} />
                    )}
                    {(d.hr_inicial != null || d.hr_final != null) && (
                        <LinhaDeDetalhe rotulo="Horímetro" valor={`${d.hr_inicial != null ? br(d.hr_inicial) : '—'} → ${d.hr_final != null ? br(d.hr_final) : '—'} h`} />
                    )}
                </section>

                <section className={`${patio.cartao} px-4 py-3`}>
                    <p className={patio.rotulo}>Atividade</p>
                    <p className="text-[16px] whitespace-pre-line">{r.descricao || '—'}</p>
                </section>

                {r.observacao && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Observação do fechamento</p>
                        <p className="text-[16px] whitespace-pre-line">{r.observacao}</p>
                    </section>
                )}

                {r.fotoAbertura && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Foto da abertura</p>
                        <FotoEvidencia src={r.fotoAbertura} alt="Foto da abertura" />
                    </section>
                )}
                {r.fotoFechamento && (
                    <section className={`${patio.cartao} px-4 py-3`}>
                        <p className={patio.rotulo}>Foto do fechamento</p>
                        <FotoEvidencia src={r.fotoFechamento} alt="Foto do fechamento" />
                    </section>
                )}
            </div>

            {temAcoes && <RodapeDeAcoes>
                {podeFechar && (
                    <Link href={`${voltar}/${dId}/close`} className={`${patio.botaoPrincipal} w-full`}>
                        <i className="fa-solid fa-flag-checkered" aria-hidden="true" /> Fechar diário
                    </Link>
                )}
                {podeEditar && (
                    <Link href={`${voltar}/${dId}/editar`} className={`${patio.botaoSecundario} flex-1`}>
                        <i className="fa-solid fa-pen" aria-hidden="true" /> Editar
                    </Link>
                )}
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
