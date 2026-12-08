// resources/js/Components/Mobile/LinhaChecklist.jsx
// Linha de checklist realizado nas listas do app (por veículo e geral), visual "Pátio".
import { Link } from '@inertiajs/react';
import { SeloEnvio } from '@/Components/Mobile/Patio';
import { diaEHora } from '@/Components/Mobile/LinhaAbastecimento';
import { resumoDoChecklist } from '@/offline/resumoChecklist';

/** Linha de checklist: dia à esquerda, nome e responsável no meio, conformidade à direita. */
export default function LinhaChecklist({ s, href, prefixo = null }) {
    const { dia, hora } = diaEHora(s.data);
    const r = resumoDoChecklist(s);
    return (
        <Link href={href} className="flex items-center gap-3 bg-white border-2 border-patio-ink rounded-lg px-3 py-3 active:bg-patio-painel">
            <div className="w-14 flex-shrink-0 text-center">
                <p className="font-patio-cond text-[22px] font-bold leading-none">{dia}</p>
                <p className="text-[13px] text-patio-cinza mt-0.5">{hora}</p>
            </div>
            <div className="flex-1 min-w-0 space-y-0.5">
                {prefixo && <p className="text-[12px] font-bold uppercase tracking-wide text-patio-cinza">{prefixo}</p>}
                <p className="text-[16px] font-semibold leading-snug line-clamp-2">{s.template_nome || 'Checklist'}</p>
                {s.responsavel && <p className="text-[13px] text-[#45453F] truncate">{s.responsavel}</p>}
                <SeloEnvio status={s._sync_status} />
            </div>
            <div className="flex items-center gap-2 flex-shrink-0">
                <div className="text-right">
                    {r.naoConformes > 0 ? (
                        <span className="inline-block px-2 py-0.5 rounded bg-red-700 text-white text-[13px] font-bold">
                            {r.naoConformes} não conf.
                        </span>
                    ) : r.total > 0 ? (
                        <span className="text-[14px] font-bold"><i className="fa-solid fa-check mr-1" aria-hidden="true" />Tudo conforme</span>
                    ) : null}
                    {r.total > 0 && <p className="text-[13px] text-[#45453F] mt-0.5">{r.conformes} de {r.total} conformes</p>}
                </div>
                <i className="fa-solid fa-chevron-right text-patio-cinza" aria-hidden="true" />
            </div>
        </Link>
    );
}
