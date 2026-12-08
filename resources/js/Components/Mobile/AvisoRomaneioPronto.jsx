// resources/js/Components/Mobile/AvisoRomaneioPronto.jsx
// -----------------------------------------------------------------------------
// Faixa sob o cabeçalho, em todas as telas do app (via MobileLayout):
//   - amarela, "Romaneio pronto", quando há romaneio esperando o aceite do
//     motorista. Não tem botão de dispensar: o aceite é obrigatório.
//   - branca e discreta quando há romaneio em andamento, como atalho.
//   - nada nos demais casos.
// O hook também faz a busca automática e o aviso no celular.
// -----------------------------------------------------------------------------
import { Link } from '@inertiajs/react';
import useRomaneiosProntos from '@/offline/hooks/useRomaneiosProntos';

export default function AvisoRomaneioPronto() {
    const { pendentes, emAndamento } = useRomaneiosProntos();

    if (pendentes.length) {
        const um = pendentes.length === 1 ? pendentes[0] : null;
        const prefixo = um?.snapshot?.veiculo?.prefixo;
        return (
            <div role="status" className="bg-patio-amarelo border-b-2 border-patio-ink text-patio-ink">
                <div className="px-3 py-2 flex items-center gap-2.5">
                    <i className="fa-solid fa-truck-ramp-box text-[22px] flex-shrink-0" aria-hidden="true" />
                    <p className="flex-1 min-w-0 leading-tight">
                        <strong className="block font-patio-cond text-[19px] font-bold uppercase">
                            {um ? 'Romaneio pronto' : `${pendentes.length} romaneios prontos`}
                        </strong>
                        <span className="block text-[14px] font-semibold line-clamp-2">
                            {um ? `${um.numero}${prefixo ? ` · ${prefixo}` : ''}: confira e aceite` : 'Confira e aceite cada um'}
                        </span>
                    </p>
                    <Link
                        href={um ? `/mobile/romaneios?versao=${um.id}` : '/mobile/romaneios'}
                        className="h-11 px-3.5 flex items-center bg-patio-ink text-white text-[14px] font-bold uppercase rounded-md whitespace-nowrap"
                    >
                        Conferir
                    </Link>
                </div>
            </div>
        );
    }

    if (emAndamento.length) {
        return (
            <Link
                href={emAndamento.length === 1 ? `/mobile/romaneios?versao=${emAndamento[0].id}` : '/mobile/romaneios'}
                className="flex items-center gap-2.5 bg-white border-b-2 border-patio-ink px-3 py-2 text-patio-ink active:bg-patio-painel"
            >
                <i className="fa-solid fa-route flex-shrink-0" aria-hidden="true" />
                <span className="flex-1 min-w-0 text-[14px] font-semibold truncate">
                    {emAndamento.length === 1
                        ? `Romaneio ${emAndamento[0].numero} em andamento`
                        : `${emAndamento.length} romaneios em andamento`}
                </span>
                <span className="text-[14px] font-bold underline underline-offset-2">Abrir</span>
            </Link>
        );
    }

    return null;
}
