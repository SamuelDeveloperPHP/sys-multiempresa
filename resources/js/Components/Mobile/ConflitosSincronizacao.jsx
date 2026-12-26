// resources/js/Components/Mobile/ConflitosSincronizacao.jsx
// -----------------------------------------------------------------------------
// O registro mudou no sistema antes de a alteração do motorista chegar lá.
// Mostra os dois valores, campo a campo, e ele decide qual vale. Um registro
// por vez; nada é gravado sem uma escolha em cada campo.
// -----------------------------------------------------------------------------

import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useLiveQuery } from 'dexie-react-hooks';
import db from '@/offline/db';
import { gruposDoConflito, valorLegivel } from '@/offline/conflitos';
import { Aviso, botao, patio } from '@/Components/Mobile/Patio';
import { formatWallClock, toLocalDMYHM } from '@/utils/datetime';

const NOMES = {
    abastecimentos: 'Abastecimento',
    diario_bordo: 'Diário de bordo',
    checklist_servicos: 'Checklist',
};

function quemMudou({ alterado_por: nome, por_voce: voce, alterado_em: em }) {
    const quem = voce ? 'Você mudou este registro em outro aparelho' : nome ? `${nome} mudou este registro no sistema` : 'Este registro mudou no sistema';
    return em ? `${quem} em ${toLocalDMYHM(new Date(em))}.` : `${quem}.`;
}

export default function ConflitosSincronizacao({ itens, resolver, onFechar, onConcluir }) {
    const item = itens[0];
    const titulo = useRef(null);
    const [escolhas, setEscolhas] = useState({});
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState(null);
    const veiculoId = item?.conflito?.registro?.veiculo_id;
    const veiculo = useLiveQuery(() => (veiculoId ? db.veiculos.get(Number(veiculoId)) : null), [veiculoId]);

    useEffect(() => {
        setEscolhas({});
        setErro(null);
        titulo.current?.focus();
    }, [item?.id]);

    useEffect(() => {
        const esc = (e) => e.key === 'Escape' && onFechar();
        window.addEventListener('keydown', esc);
        return () => window.removeEventListener('keydown', esc);
    }, [onFechar]);

    if (!item?.conflito) return null;

    const { conflito } = item;
    const exclusao = item.op === 'delete';
    const grupos = gruposDoConflito(conflito);
    const faltam = grupos.filter((g) => !escolhas[g.grupo]).length;

    const confirmar = async (decisao) => {
        setSalvando(true);
        setErro(null);
        try {
            await resolver(item.id, decisao);
            if (itens.length === 1) onConcluir();
        } catch {
            setErro('Não foi possível guardar a decisão no aparelho. Tente de novo.');
        } finally {
            setSalvando(false);
        }
    };

    return createPortal(
        <div className="fixed inset-0 z-[70] bg-patio-bg text-patio-ink font-patio flex flex-col" role="dialog" aria-modal="true" aria-labelledby="conflito-titulo">
            <header className="bg-patio-ink text-white flex items-center gap-2 pl-4 pr-2 h-16 flex-shrink-0">
                <h2 id="conflito-titulo" ref={titulo} tabIndex={-1} className="flex-1 min-w-0 truncate font-patio-cond text-[24px] font-bold uppercase leading-none focus:outline-none">
                    {exclusao ? 'Excluir ou manter?' : 'Qual valor vale?'}
                </h2>
                {itens.length > 1 && <span className="text-[14px] text-patio-claro whitespace-nowrap">Restam {itens.length}</span>}
                <button type="button" onClick={onFechar} aria-label="Decidir depois" className="w-11 h-11 flex items-center justify-center rounded-md active:bg-white/10">
                    <i className="fa-solid fa-xmark text-xl" aria-hidden="true" />
                </button>
            </header>

            <div className="flex-1 overflow-y-auto p-4 space-y-4">
                <div>
                    <p className="font-patio-cond text-[22px] font-bold leading-tight">
                        {NOMES[item.table] || 'Registro'}{veiculo ? `, ${veiculo.placa || veiculo.prefixo}` : ''}
                    </p>
                    {conflito.registro.data && <p className="text-[15px] text-patio-cinza">{formatWallClock(conflito.registro.data).slice(0, 17)}</p>}
                </div>
                <Aviso tipo="atencao">
                    {quemMudou(conflito)} {exclusao ? 'Você pediu para excluir a versão anterior.' : 'A sua alteração ainda não foi gravada.'}
                </Aviso>
                {erro && <Aviso tipo="erro">{erro}</Aviso>}

                {exclusao ? (
                    <section className={`${patio.cartao} divide-y-2 divide-patio-painel`}>
                        {conflito.campos.map((c) => (
                            <div key={c.campo} className="px-4 py-3">
                                <p className={patio.rotulo}>{c.rotulo}</p>
                                <p className="text-[15px] text-patio-cinza break-words">Antes: {valorLegivel(c, c.meu)}</p>
                                <p className="text-[17px] font-semibold break-words">Agora: {valorLegivel(c, c.servidor)}</p>
                            </div>
                        ))}
                    </section>
                ) : grupos.map(({ grupo, campos }) => (
                    <fieldset key={grupo} className="space-y-2">
                        <legend className={patio.rotulo}>{campos.map((c) => c.rotulo).join(', ')}</legend>
                        {[['meu', 'O seu'], ['servidor', 'O do sistema']].map(([lado, nome]) => {
                            const ativo = escolhas[grupo] === lado;
                            return (
                                <label key={lado} className={`flex items-start gap-3 rounded-md border-2 border-patio-ink px-4 py-3 cursor-pointer focus-within:ring-4 focus-within:ring-patio-amarelo ${ativo ? 'bg-patio-ink text-white' : 'bg-white'}`}>
                                    <input
                                        type="radio"
                                        name={`conflito-${item.id}-${grupo}`}
                                        checked={ativo}
                                        onChange={() => setEscolhas((e) => ({ ...e, [grupo]: lado }))}
                                        className={`mt-1 w-5 h-5 border-2 text-patio-ink focus:ring-0 focus:ring-offset-0 ${ativo ? 'border-patio-amarelo' : 'border-patio-ink'}`}
                                    />
                                    <span className="flex-1 min-w-0">
                                        <span className={`block text-[13px] font-bold uppercase tracking-wide ${ativo ? 'text-patio-amarelo' : 'text-patio-cinza'}`}>{nome}</span>
                                        {campos.map((c) => <Valor key={c.campo} campo={c} lado={lado} varios={campos.length > 1} payload={item.payload} />)}
                                    </span>
                                </label>
                            );
                        })}
                    </fieldset>
                ))}
            </div>

            <footer className="flex-shrink-0 bg-white border-t-2 border-patio-ink p-3 space-y-2 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
                {exclusao ? (
                    <div className="grid grid-cols-2 gap-2">
                        <button type="button" disabled={salvando} onClick={() => confirmar('excluir')} className={botao('perigo', 'compacto')}>Excluir</button>
                        <button type="button" disabled={salvando} onClick={() => confirmar('manter')} className={botao('principal', 'compacto')}>Manter</button>
                    </div>
                ) : (
                    <>
                        {faltam > 0 && <p className="text-[14px] text-center text-patio-cinza">{faltam === 1 ? 'Falta 1 escolha.' : `Faltam ${faltam} escolhas.`}</p>}
                        <button type="button" disabled={salvando || faltam > 0} onClick={() => confirmar(escolhas)} className={`${patio.botaoPrincipal} w-full`}>
                            Confirmar
                        </button>
                    </>
                )}
            </footer>
        </div>,
        document.body
    );
}

function Valor({ campo, lado, varios, payload }) {
    if (campo.tipo === 'foto') {
        const src = lado === 'meu' ? payload?.[campo.chaves[0]] : campo.servidor;
        return src
            ? <img src={src} alt={lado === 'meu' ? 'Sua foto nova' : 'Foto do sistema'} className="mt-1 max-h-40 rounded border-2 border-patio-ink bg-white" />
            : <span className="block text-[18px] font-semibold">Sem foto</span>;
    }
    return (
        <span className="block text-[18px] font-semibold break-words whitespace-pre-line">
            {varios && <span className="text-[14px] font-normal">{campo.rotulo}: </span>}
            {valorLegivel(campo, campo[lado])}
        </span>
    );
}
