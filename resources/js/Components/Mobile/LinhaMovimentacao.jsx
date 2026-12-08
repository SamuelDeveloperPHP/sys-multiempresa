// resources/js/Components/Mobile/LinhaMovimentacao.jsx
// Cartão de locação (movimentação do veículo) das listas do app, visual "Pátio":
// situação, trajeto A → B, datas e condutor.
import { Link } from '@inertiajs/react';
import { dataCurta, pontaDoTrajeto, situacaoDaMovimentacao } from '@/offline/movimentacoes';

const TONS = {
    ativa: 'bg-patio-amarelo text-patio-ink',
    agendada: 'bg-white text-patio-ink border-2 border-patio-ink',
    atrasada: 'bg-red-700 text-white',
    fim: 'bg-patio-painel text-[#45453F]',
};

function Ponta({ letra, texto, condutor }) {
    return (
        <div className="flex items-start gap-2.5 min-w-0">
            <span className="w-7 h-7 flex-shrink-0 flex items-center justify-center rounded bg-patio-ink text-patio-amarelo font-patio-cond text-[16px] font-bold">
                {letra}
            </span>
            <div className="min-w-0">
                <p className="text-[16px] font-bold leading-snug break-words">{texto}</p>
                {condutor && <p className="text-[13px] text-[#45453F]">Condutor: {condutor}</p>}
            </div>
        </div>
    );
}

/** href: com link (lista geral, leva às locações do veículo); sem, só o cartão. */
export default function LinhaMovimentacao({ l, href = null, prefixo = null }) {
    const situacao = situacaoDaMovimentacao(l);
    const inicio = dataCurta(l.data_inicio);
    const fim = dataCurta(l.data_fim);
    const prevista = dataCurta(l.data_prevista);

    const conteudo = (
        <>
            <div className="flex items-center justify-between gap-2 mb-2.5">
                <p className="text-[12px] font-bold uppercase tracking-wide text-patio-cinza truncate">
                    {prefixo ? `${prefixo} · ` : ''}Locação #{l.id}
                </p>
                <span className={`flex-shrink-0 px-2 py-0.5 rounded text-[12px] font-bold uppercase tracking-wide ${TONS[situacao.tom]}`}>
                    {situacao.rotulo}
                </span>
            </div>
            <div className="space-y-2">
                <Ponta letra="A" texto={pontaDoTrajeto(l.origem_endereco, l.filial_origem)} condutor={l.condutor} />
                <Ponta letra="B" texto={pontaDoTrajeto(l.destino_endereco, l.filial_destino)} condutor={l.condutor_destino} />
            </div>
            <p className="mt-2.5 pt-2 border-t-2 border-patio-painel text-[14px] text-[#45453F]">
                Saída <strong className="text-patio-ink">{inicio || '—'}</strong>
                {fim
                    ? <> · Encerrada <strong className="text-patio-ink">{fim}</strong></>
                    : prevista && <> · Previsão <strong className={situacao.tom === 'atrasada' ? 'text-red-700' : 'text-patio-ink'}>{prevista}</strong></>}
            </p>
        </>
    );

    if (!href) {
        return <div className="bg-white border-2 border-patio-ink rounded-lg px-3 py-3">{conteudo}</div>;
    }
    return (
        <Link href={href} className="block bg-white border-2 border-patio-ink rounded-lg px-3 py-3 active:bg-patio-painel">
            {conteudo}
        </Link>
    );
}
