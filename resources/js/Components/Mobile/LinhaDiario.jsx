// resources/js/Components/Mobile/LinhaDiario.jsx
// Linha de diário de bordo das listas do app (por veículo e geral), visual "Pátio".
import { Link } from '@inertiajs/react';
import { SeloEnvio } from '@/Components/Mobile/Patio';
import { diaEHora } from '@/Components/Mobile/LinhaAbastecimento';
import { resumoDoDiario } from '@/offline/resumoDiario';
import { formatMinutos } from '@/utils/datetime';

const br = (n) => Number(n || 0).toLocaleString('pt-BR');

/** Selo do ciclo ainda aberto (falta fechar). */
export function SeloAberto() {
    return (
        <span className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded border-2 border-patio-ink bg-patio-amarelo text-patio-ink text-[12px] font-bold uppercase tracking-wide">
            <span className="w-2 h-2 rounded-full bg-patio-ink" aria-hidden="true" /> Aberto
        </span>
    );
}

/** Linha de diário: dia do início à esquerda, atividade no meio, distância e tempo à direita. */
export default function LinhaDiario({ d, href, prefixo = null }) {
    const r = resumoDoDiario(d);
    const { dia, hora } = diaEHora(r.inicio);
    return (
        <Link href={href} className="flex items-center gap-3 bg-white border-2 border-patio-ink rounded-lg px-3 py-3 active:bg-patio-painel">
            <div className="w-14 flex-shrink-0 text-center">
                <p className="font-patio-cond text-[22px] font-bold leading-none">{dia}</p>
                <p className="text-[13px] text-patio-cinza mt-0.5">{hora}</p>
            </div>
            <div className="flex-1 min-w-0 space-y-0.5">
                {prefixo && <p className="text-[12px] font-bold uppercase tracking-wide text-patio-cinza">{prefixo}</p>}
                <p className="text-[16px] font-semibold leading-snug line-clamp-2">{r.descricao || 'Sem descrição'}</p>
                {d.responsavel && <p className="text-[13px] text-[#45453F] truncate">{d.responsavel}</p>}
                <SeloEnvio status={d._sync_status} />
            </div>
            <div className="flex items-center gap-2 flex-shrink-0">
                <div className="text-right space-y-0.5">
                    {r.aberto ? (
                        <SeloAberto />
                    ) : (
                        r.percorrido !== null && <p className="text-[16px] font-bold">{br(r.percorrido)} {r.unidade}</p>
                    )}
                    {r.minutos > 0 && <p className="text-[13px] text-[#45453F]">{formatMinutos(r.minutos)}</p>}
                </div>
                <i className="fa-solid fa-chevron-right text-patio-cinza" aria-hidden="true" />
            </div>
        </Link>
    );
}
