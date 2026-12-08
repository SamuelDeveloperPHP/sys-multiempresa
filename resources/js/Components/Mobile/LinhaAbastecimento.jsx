// resources/js/Components/Mobile/LinhaAbastecimento.jsx
// Linha de abastecimento das listas do app (por veículo e geral), visual "Pátio".
import { Link } from '@inertiajs/react';
import { SeloEnvio } from '@/Components/Mobile/Patio';

/** Dia e hora como o motorista anotou (sem converter fuso). */
export function diaEHora(valor) {
    const m = String(valor || '').match(/(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    return m ? { dia: `${m[3]}/${m[2]}`, hora: `${m[4]}:${m[5]}` } : { dia: '—', hora: '' };
}

export const reais = (v) => `R$ ${Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
export const litros = (v) => `${Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 })} L`;

/** Linha de abastecimento: dia à esquerda, litros e combustível em destaque, valor à direita. */
export default function LinhaAbastecimento({ a, href, prefixo = null }) {
    const { dia, hora } = diaEHora(a.data);
    const leitura = a.hr_atual != null && a.km_atual == null
        ? `${Number(a.hr_atual).toLocaleString('pt-BR')} h`
        : a.km_atual != null ? `${Number(a.km_atual).toLocaleString('pt-BR')} km` : null;
    return (
        <Link href={href} className="flex items-center gap-3 bg-white border-2 border-patio-ink rounded-lg px-3 py-3 active:bg-patio-painel">
            <div className="w-14 flex-shrink-0 text-center">
                <p className="font-patio-cond text-[22px] font-bold leading-none">{dia}</p>
                <p className="text-[13px] text-patio-cinza mt-0.5">{hora}</p>
            </div>
            <div className="flex-1 min-w-0 space-y-0.5">
                {prefixo && <p className="text-[12px] font-bold uppercase tracking-wide text-patio-cinza">{prefixo}</p>}
                <p className="font-patio-cond text-[22px] font-bold leading-none truncate">
                    {litros(a.quantidade)} <span className="text-[16px]">{a.combustivel || '—'}</span>
                </p>
                <p className="text-[13px] text-[#45453F] truncate">{a.fornecedor || '—'}</p>
                <SeloEnvio status={a._sync_status} />
            </div>
            <div className="flex items-center gap-2 flex-shrink-0">
                <div className="text-right">
                    <p className="text-[16px] font-bold">{reais(a.valor_total)}</p>
                    {leitura && <p className="text-[13px] text-[#45453F] mt-0.5">{leitura}</p>}
                </div>
                <i className="fa-solid fa-chevron-right text-patio-cinza" aria-hidden="true" />
            </div>
        </Link>
    );
}
