// resources/js/Components/Mobile/Patio.jsx
// -----------------------------------------------------------------------------
// Peças do visual "Pátio" do app de campo: alto contraste para sol forte,
// alvos grandes para mão de luva. As telas passam para este visual aos poucos
// (início, veículos, abastecimento, diário de bordo, checklist, romaneio, locações, perfil e defeito 3D já usam); as que ainda não passaram
// continuam com o estilo antigo.
// -----------------------------------------------------------------------------

// Botões em dois tamanhos. Não dá para encolher um botão acrescentando
// h-12 / text-[17px] depois das classes dele: no CSS gerado vence a classe que
// aparece por último na folha (h-14 vem depois de h-12), não a última da lista.
const BOTAO_BASE = 'flex items-center justify-center gap-2 rounded-md border-2 font-patio-cond font-bold uppercase tracking-wide disabled:opacity-60';
const BOTAO_TAMANHO = {
    normal: 'h-14 px-4 text-[20px]',
    compacto: 'h-12 px-3 text-[17px]',
};
const BOTAO_COR = {
    principal: 'border-patio-ink bg-patio-amarelo text-patio-ink active:translate-y-px',
    secundario: 'border-patio-ink bg-white text-patio-ink active:bg-patio-painel',
    perigo: 'border-red-700 bg-white text-red-700 active:bg-red-50',
};

/** Classes de botão: tipo 'principal' | 'secundario' | 'perigo'; tamanho 'normal' | 'compacto'. */
export function botao(tipo = 'secundario', tamanho = 'normal') {
    return `${BOTAO_BASE} ${BOTAO_TAMANHO[tamanho] || BOTAO_TAMANHO.normal} ${BOTAO_COR[tipo] || BOTAO_COR.secundario}`;
}

// Classes prontas. O @tailwindcss/forms pinta borda e anel azuis no foco:
// por isso focus:border-patio-ink e o anel amarelo explícito.
export const patio = {
    rotulo: 'block text-[13px] font-bold uppercase tracking-wide text-[#45453F] mb-1.5',
    entrada: 'w-full h-14 px-4 rounded-md border-2 border-patio-ink bg-white text-[20px] font-semibold text-patio-ink placeholder:text-[#9A9A92] placeholder:font-normal focus:outline-none focus:border-patio-ink focus:ring-4 focus:ring-patio-amarelo disabled:bg-patio-painel disabled:text-patio-cinza',
    entradaComErro: 'border-red-700 focus:border-red-700 focus:ring-red-200',
    textoLongo: 'w-full px-4 py-3 rounded-md border-2 border-patio-ink bg-white text-[17px] text-patio-ink placeholder:text-[#9A9A92] focus:outline-none focus:border-patio-ink focus:ring-4 focus:ring-patio-amarelo resize-none',
    // Mesmo campo, marcado como faltando (troca borda e fundo em vez de sobrepor).
    textoLongoComErro: 'w-full px-4 py-3 rounded-md border-2 border-red-700 bg-red-50 text-[17px] text-patio-ink placeholder:text-[#9A9A92] focus:outline-none focus:border-red-700 focus:ring-4 focus:ring-red-200 resize-none',
    sufixo: 'absolute right-4 top-1/2 -translate-y-1/2 text-[16px] font-bold text-patio-cinza pointer-events-none',
    erroDoCampo: 'mt-1 text-[13px] font-semibold text-red-700',
    botaoPrincipal: botao('principal'),
    botaoSecundario: botao('secundario'),
    botaoPerigo: botao('perigo'),
    cartao: 'bg-white border-2 border-patio-ink rounded-lg',
    titulo: 'font-patio-cond text-[20px] font-bold uppercase leading-none',
};

/**
 * Classes dos campos numéricos compartilhados (IntegerInput, DecimalInput,
 * MoneyInput): "patio" nas telas já migradas, "padrao" nas demais.
 */
export function estiloCampoNumerico({ variante = 'padrao', erro = false, desabilitado = false, sufixo = false }) {
    if (variante === 'patio') {
        return {
            rotulo: patio.rotulo,
            obrigatorio: 'text-red-700 ml-0.5',
            entrada: `${patio.entrada} ${sufixo ? 'pr-14' : ''} ${erro ? patio.entradaComErro : ''}`,
            sufixo: patio.sufixo,
            erro: patio.erroDoCampo,
        };
    }
    return {
        rotulo: 'block text-sm font-medium text-gray-700 mb-1',
        obrigatorio: 'text-red-500 ml-0.5',
        entrada: `w-full px-3 py-2.5 ${sufixo ? 'pr-12' : ''} rounded-lg border text-base text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-2 transition-colors ${
            erro ? 'border-red-300 focus:border-red-500 focus:ring-red-200' : 'border-gray-200 focus:border-[#557bbb] focus:ring-[#557bbb]/30'
        } ${desabilitado ? 'bg-gray-50 text-gray-500' : 'bg-white'}`,
        sufixo: 'absolute right-3 top-1/2 -translate-y-1/2 text-sm text-gray-500 font-medium',
        erro: 'mt-1 text-xs text-red-600 font-medium',
    };
}

/** Rótulo + campo + mensagem de erro do campo. */
export function Campo({ rotulo, obrigatorio = false, htmlFor, erro, dica, children }) {
    return (
        <div>
            {rotulo && (
                <label htmlFor={htmlFor} className={patio.rotulo}>
                    {rotulo}
                    {obrigatorio && <span className="text-red-700 ml-0.5" aria-hidden="true">*</span>}
                </label>
            )}
            {children}
            {dica && !erro && <p className="mt-1 text-[13px] text-patio-cinza">{dica}</p>}
            {erro && <p className={patio.erroDoCampo}>{erro}</p>}
        </div>
    );
}

/** Escolha única em botões grandes (no lugar da lista suspensa, ruim de usar com luva). */
export function Opcoes({ rotulo, opcoes, valor, onChange, obrigatorio = false, colunas = 3 }) {
    const grade = { 2: 'grid-cols-2', 3: 'grid-cols-3', 4: 'grid-cols-4' }[colunas] || 'grid-cols-3';
    return (
        <fieldset>
            <legend className={patio.rotulo}>
                {rotulo}
                {obrigatorio && <span className="text-red-700 ml-0.5" aria-hidden="true">*</span>}
            </legend>
            <div className={`grid ${grade} gap-2`} role="radiogroup" aria-label={rotulo}>
                {opcoes.map((o) => {
                    const ativo = valor === o;
                    return (
                        <button
                            key={o}
                            type="button"
                            role="radio"
                            aria-checked={ativo}
                            onClick={() => onChange(o)}
                            className={`h-12 px-1 rounded-md border-2 border-patio-ink text-[15px] font-bold leading-tight ${
                                ativo ? 'bg-patio-ink text-patio-amarelo' : 'bg-white text-patio-ink active:bg-patio-painel'
                            }`}
                        >
                            {o}
                        </button>
                    );
                })}
            </div>
        </fieldset>
    );
}

const AVISOS = {
    erro: { caixa: 'bg-red-50 border-red-700 text-red-800', icone: 'fa-circle-exclamation' },
    pendente: { caixa: 'bg-[#FFF4CC] border-patio-ink text-patio-ink', icone: 'fa-cloud-arrow-up' },
    atencao: { caixa: 'bg-[#FFF4CC] border-patio-ink text-patio-ink', icone: 'fa-triangle-exclamation' },
    info: { caixa: 'bg-white border-patio-claro text-[#45453F]', icone: 'fa-circle-info' },
    ok: { caixa: 'bg-white border-patio-ink text-patio-ink', icone: 'fa-circle-check' },
};

/** Faixa de aviso. Erros são anunciados ao leitor de tela. */
export function Aviso({ tipo = 'info', children, className = '' }) {
    const a = AVISOS[tipo] || AVISOS.info;
    return (
        <div role={tipo === 'erro' ? 'alert' : undefined} className={`flex items-start gap-2 border-2 rounded-md px-3 py-2.5 text-[15px] font-semibold ${a.caixa} ${className}`}>
            <i className={`fa-solid ${a.icone} mt-0.5`} aria-hidden="true" />
            <span className="flex-1">{children}</span>
        </div>
    );
}

/** Aviso das telas de detalhe enquanto o registro do aparelho não chegou ao servidor. */
export function AvisoDeEnvio({ status, detalhe = '' }) {
    if (!status || status === 'synced') return null;
    if (status === 'conflict') {
        return <Aviso tipo="atencao">Este registro mudou no sistema. Toque no botão de envio, no alto da tela, para decidir qual valor vale.</Aviso>;
    }
    return <Aviso tipo="pendente">Ainda não foi enviado ao servidor.{detalhe && ` ${detalhe}`}</Aviso>;
}

const SELOS = {
    pending_create: { texto: 'Não enviado', classe: 'bg-patio-amarelo text-patio-ink' },
    pending_update: { texto: 'Editado', classe: 'bg-patio-amarelo text-patio-ink' },
    pending_delete: { texto: 'A excluir', classe: 'bg-red-700 text-white' },
    rejected: { texto: 'Rejeitado', classe: 'bg-red-700 text-white' },
    conflict: { texto: 'Decidir', classe: 'bg-red-700 text-white' },
};

/** Selo do estado de envio; nada quando o registro já está no servidor. */
export function SeloEnvio({ status }) {
    const s = SELOS[status];
    if (!s) return null;
    return <span className={`inline-block px-2 py-0.5 rounded text-[12px] font-bold uppercase tracking-wide ${s.classe}`}>{s.texto}</span>;
}

/** Faixa preta com a placa em amarelo, continuando o cabeçalho. */
export function FaixaVeiculo({ veiculo, children }) {
    if (!veiculo && !children) return null;
    return (
        <section className="bg-patio-ink text-white px-4 pb-4 pt-1 space-y-3">
            {veiculo && <div className="flex items-center gap-3 min-w-0">
                <span className="inline-block px-2.5 py-1 border-2 border-patio-amarelo rounded text-patio-amarelo font-patio-cond text-[22px] font-bold tracking-wider leading-none flex-shrink-0">
                    {veiculo.placa || veiculo.prefixo || 'Sem placa'}
                </span>
                <p className="text-[15px] text-patio-claro leading-snug truncate">
                    {[veiculo.marca, veiculo.modelo].filter(Boolean).join(' ') || veiculo.prefixo || ''}
                </p>
            </div>}
            {children}
        </section>
    );
}

/** Número em destaque dentro da faixa preta (total, distância, tempo...). */
export function Destaque({ rotulo, valor, amarelo = false }) {
    return (
        <div className="bg-[#262624] rounded-md px-3 py-2.5 min-w-0">
            <p className="text-[12px] font-bold uppercase tracking-wider text-patio-claro">{rotulo}</p>
            <p className={`font-patio-cond text-[26px] font-bold leading-tight truncate ${amarelo ? 'text-patio-amarelo' : ''}`}>{valor}</p>
        </div>
    );
}

/** Linha "rótulo ... valor" dos cartões de detalhe. */
export function LinhaDeDetalhe({ rotulo, valor }) {
    return (
        <div className="flex items-baseline justify-between gap-3 px-4 py-3">
            <span className="text-[14px] text-[#45453F]">{rotulo}</span>
            <span className="text-[16px] font-bold text-right">{valor}</span>
        </div>
    );
}

/** Foto tirada no formulário: botão grande para a câmera, depois prévia com "tirar outra" e "remover". */
export function FotoDoFormulario({ rotulo, textoDoBotao, foto, onTirar, onRemover }) {
    return (
        <div>
            <p className={patio.rotulo}>{rotulo}</p>
            {foto ? (
                <div className="space-y-2">
                    <img src={foto} alt={rotulo} className="w-full h-48 object-cover rounded-md border-2 border-patio-ink" />
                    <div className="grid grid-cols-2 gap-2">
                        <button type="button" onClick={onTirar} className={patio.botaoSecundario}>
                            <i className="fa-solid fa-camera-rotate" aria-hidden="true" /> Tirar outra
                        </button>
                        <button type="button" onClick={onRemover} className={patio.botaoPerigo}>
                            <i className="fa-solid fa-trash" aria-hidden="true" /> Remover
                        </button>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={onTirar}
                    className="w-full h-20 border-2 border-dashed border-patio-ink rounded-md bg-white flex items-center justify-center gap-3 font-patio-cond text-[20px] font-bold uppercase active:bg-patio-painel"
                >
                    <i className="fa-solid fa-camera text-[26px]" aria-hidden="true" />
                    {textoDoBotao}
                </button>
            )}
        </div>
    );
}

/**
 * Rodapé fixo com as ações do formulário (fica acima do teclado e da área do
 * gesto). Os botões quebram linha: um botão com w-full ocupa a primeira sozinho.
 */
export function RodapeDeAcoes({ children, erro }) {
    return (
        <div className="fixed bottom-0 inset-x-0 z-30 bg-patio-bg border-t-2 border-patio-ink px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] space-y-2">
            {erro && <Aviso tipo="erro">{erro}</Aviso>}
            <div className="flex flex-wrap gap-2">{children}</div>
        </div>
    );
}
