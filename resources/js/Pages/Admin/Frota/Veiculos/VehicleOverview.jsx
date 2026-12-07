import { addressText } from '../Locacoes/movement-address';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

const dateLabel = value => {
    if (!value) return 'Não informada';
    const [y, m, d] = String(value).slice(0, 10).split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('pt-BR');
};

export function VehicleFacts({ items }) {
    return <dl className="vd-facts">{items.map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value == null || value === '' ? 'Não informado' : value}</dd></div>)}</dl>;
}

export default function VehicleOverview({ veiculo, onNavigate }) {
    const [imageError, setImageError] = useState(false);
    const locacao = veiculo.locacao_atual;
    const driver = locacao?.funcionario_destino;
    return <div className="vd-overview">
        <section className="vd-identity" aria-labelledby="vd-identity-title">
            <div className="vd-photo">{imageError || !veiculo.imagem
                ? <div className="vd-photo-empty"><i className="fa-solid fa-truck" aria-hidden="true" /><span>Imagem não cadastrada</span></div>
                : <img src={route('admin.frota.veiculos.imagem-principal', veiculo.id)} alt={`${veiculo.marca ?? ''} ${veiculo.modelo ?? ''} — ${veiculo.prefixo}`} onError={() => setImageError(true)} />}</div>
            <div className="vd-identity-heading"><h3 id="vd-identity-title">{[veiculo.marca, veiculo.modelo].filter(Boolean).join(' ') || 'Identificação do veículo'}</h3><p>{veiculo.tipo_veiculo?.nome || veiculo.categoria?.nome_categoria || 'Tipo não informado'}{veiculo.ano ? ` • ${veiculo.ano}` : ''}</p></div>
            <button className="vd-text-button" onClick={() => onNavigate('galeria')}>Consultar biblioteca de arquivos <i className="fa-solid fa-arrow-right" aria-hidden="true" /></button>
        </section>
        <section className="vd-box" aria-labelledby="vd-registration-title"><h3 id="vd-registration-title">Identificação e cadastro</h3>
            <VehicleFacts items={[
                ['Placa', veiculo.placa], ['Prefixo', veiculo.prefixo], ['Categoria', veiculo.categoria?.nome_categoria], ['Subcategoria', veiculo.subcategoria?.nome_subcategoria],
                ['Chassi / número de série', veiculo.nun_serie_chassi], ['Renavam', veiculo.renavam], ['Filial base', veiculo.obra?.nome_fantasia], ['Combustível padrão', veiculo.combustivel_padrao?.nome],
            ]} />
        </section>
        <section className="vd-box" aria-labelledby="vd-allocation-title"><div className="vd-box-heading"><h3 id="vd-allocation-title">Vínculo operacional</h3><span className={`vd-tag ${locacao ? 'vd-tag-green' : ''}`}>{locacao ? 'Movimentação em andamento' : 'Sem movimentação ativa'}</span></div>
            <VehicleFacts items={[
                ['Condutor vinculado', driver?.nome || 'Sem condutor vinculado'], ['Filial de destino', locacao?.obra_destino?.nome_fantasia || 'Sem destino vinculado'],
                ['Início da movimentação', locacao ? dateLabel(locacao.data_inicio) : 'Sem movimentação ativa'], ['Retorno previsto', locacao?.data_prevista ? dateLabel(locacao.data_prevista) : 'Não informado'],
            ]} />
            <button className="vd-text-button" onClick={() => onNavigate('locacoes')}>Consultar histórico de movimentações <i className="fa-solid fa-arrow-right" aria-hidden="true" /></button>
        </section>
        <section className="vd-box" aria-labelledby="vd-routine-title"><h3 id="vd-routine-title">Rotina do veículo</h3>
            <div className="vd-shortcuts">
                <button onClick={() => onNavigate('preventivas')}><i className="fa-solid fa-calendar-check" aria-hidden="true" /><span>Planejamento preventivo<small>{veiculo.preventiva?.nome_preventiva || 'Consultar os ciclos cadastrados'}</small></span><i className="fa-solid fa-chevron-right" aria-hidden="true" /></button>
                <button onClick={() => onNavigate('medicoes')}><i className="fa-solid fa-gauge-high" aria-hidden="true" /><span>Leituras e medições<small>Hodômetro e horas de operação</small></span><i className="fa-solid fa-chevron-right" aria-hidden="true" /></button>
                <Link href={route('admin.frota.diario.index', {q: veiculo.prefixo})}><i className="fa-solid fa-book" aria-hidden="true" /><span>Diário de bordo<small>Acompanhar os registros da operação</small></span><i className="fa-solid fa-chevron-right" aria-hidden="true" /></Link>
            </div>
        </section>
        {veiculo.observacao && <section className="vd-box vd-full"><h3>Observações</h3><p className="vd-observations">{veiculo.observacao}</p></section>}
    </div>;
}

export function VehicleAllocations({ veiculo }) {
    const [page, setPage] = useState(1);
    const records = [...(veiculo.locacoes || [])].sort((a, b) => String(b.data_inicio || '').localeCompare(String(a.data_inicio || '')) || b.id - a.id);
    const pages = Math.max(1, Math.ceil(records.length / 10));
    return <section className="vd-box vd-allocations"><div className="vd-box-heading"><h3>Histórico de movimentações</h3><Link className="vd-text-button" href={route('admin.frota.locacoes.show', veiculo.id)}>Gerenciar movimentações <i className="fa-solid fa-arrow-up-right-from-square" aria-hidden="true" /></Link></div>
        <div className="vd-table-scroll" tabIndex="0" role="region" aria-label="Histórico de movimentações do veículo"><table><thead><tr><th>Origem / destino</th><th>Condutor</th><th>Início</th><th>Previsão de retorno</th><th>Encerramento</th></tr></thead><tbody>{records.slice((page - 1) * 10, page * 10).map(item => <tr key={item.id}><td><span className="block">{addressText(item.origem_endereco)}</span><span className="block text-[#5e7594]">→ {addressText(item.destino_endereco)}</span></td><td>{item.funcionario_destino?.nome || 'Não informado'}</td><td>{dateLabel(item.data_inicio)}</td><td>{dateLabel(item.data_prevista)}</td><td>{item.data_fim ? dateLabel(item.data_fim) : 'Sem encerramento'}</td></tr>)}{!records.length && <tr><td colSpan="5">Este veículo ainda não possui movimentações cadastradas.</td></tr>}</tbody></table></div>
        <div className="vd-pagination"><span>{records.length} registro(s)</span><div><button disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button><span>{page} de {pages}</span><button disabled={page >= pages} onClick={() => setPage(page + 1)}>Próxima</button></div></div>
    </section>;
}
