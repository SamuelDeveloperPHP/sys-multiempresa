// resources/js/Components/Mobile/CargaDoRomaneio.jsx
// -----------------------------------------------------------------------------
// O conteúdo do romaneio para o motorista conferir, no visual "Pátio": trajeto,
// quem leva e quem recebe, e cada item da carga com os totais. Mesmos dados do
// Cargo do painel (Admin/Frota/Romaneios/shared.jsx), arrumados para celular.
// -----------------------------------------------------------------------------
import { patio, LinhaDeDetalhe } from '@/Components/Mobile/Patio';
import { addressText } from '@/Pages/Admin/Frota/Locacoes/movement-address';
import { numeroBr } from '@/offline/romaneiosProntos';

function Ponto({ rotulo, icone, endereco }) {
    return (
        <div className="flex items-start gap-3 px-4 py-3">
            <span className="w-9 h-9 flex-shrink-0 rounded-md bg-patio-ink text-patio-amarelo flex items-center justify-center">
                <i className={`fa-solid ${icone}`} aria-hidden="true" />
            </span>
            <div className="min-w-0">
                <p className="text-[12px] font-bold uppercase tracking-wider text-patio-cinza">{rotulo}</p>
                <p className="text-[16px] font-semibold leading-snug">{addressText(endereco)}</p>
            </div>
        </div>
    );
}

export default function CargaDoRomaneio({ snapshot }) {
    if (!snapshot) return null;
    const itens = snapshot.itens || [];
    const veiculo = snapshot.veiculo || {};

    return (
        <div className="space-y-3">
            <section className={`${patio.cartao} divide-y-2 divide-patio-painel`}>
                <Ponto rotulo="Origem" icone="fa-warehouse" endereco={snapshot.origem_endereco} />
                <Ponto rotulo="Destino" icone="fa-location-dot" endereco={snapshot.destino_endereco} />
            </section>

            <section className={`${patio.cartao} divide-y-2 divide-patio-painel`}>
                <LinhaDeDetalhe rotulo="Veículo" valor={[veiculo.prefixo, veiculo.placa].filter(Boolean).join(' · ') || '—'} />
                <LinhaDeDetalhe rotulo="Motorista" valor={snapshot.motorista_nome || '—'} />
                <LinhaDeDetalhe rotulo="Destinatário" valor={snapshot.destinatario || '—'} />
            </section>

            <section className="space-y-2">
                <h2 className={patio.rotulo}>Carga · {itens.length} {itens.length === 1 ? 'item' : 'itens'}</h2>
                <ol className="space-y-2">
                    {itens.map((item, i) => (
                        <li key={i} className="flex items-start gap-3 bg-white border-2 border-patio-ink rounded-lg px-3 py-3">
                            <span className="w-8 h-8 flex-shrink-0 rounded-md bg-patio-painel font-patio-cond text-[18px] font-bold flex items-center justify-center">
                                {i + 1}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-[16px] font-semibold leading-snug">{item.descricao}</p>
                                <p className="text-[14px] text-[#45453F] mt-0.5">
                                    <strong className="text-patio-ink">{numeroBr(item.quantidade)} {item.unidade}</strong>
                                    {' · '}{numeroBr(item.volumes)} {Number(item.volumes) === 1 ? 'volume' : 'volumes'}
                                    {' · '}{numeroBr(item.peso_kg)} kg
                                </p>
                            </div>
                        </li>
                    ))}
                </ol>
                <div className="flex items-center justify-between gap-3 bg-patio-ink text-white rounded-lg px-4 py-3">
                    <span className="text-[13px] font-bold uppercase tracking-wider text-patio-claro">Total</span>
                    <span className="font-patio-cond text-[22px] font-bold">
                        {numeroBr(snapshot.volumes_total)} vol · {numeroBr(snapshot.peso_total_kg)} kg
                    </span>
                </div>
            </section>
        </div>
    );
}
