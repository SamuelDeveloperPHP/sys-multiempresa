// resources/js/Components/Mobile/ItemDoChecklist.jsx
// Um item do checklist para responder (registrar e editar), visual "Pátio":
// Conforme / Não conforme em botões grandes, descrição obrigatória da não
// conformidade e, no registro, a foto do item.
import { patio, botao } from '@/Components/Mobile/Patio';

export default function ItemDoChecklist({
    numero,
    nome,
    critico = false,
    obrigatorio = true,
    resposta,
    onResponder,
    onDescrever,
    foto = undefined,      // undefined: item sem foto nesta tela (edição)
    onTirarFoto,
    onRemoverFoto,
}) {
    const ok = resposta?.ok;
    const descricao = resposta?.obs || '';
    const faltaDescricao = ok === false && !descricao.trim();
    const borda = ok === true ? 'border-patio-ink' : ok === false ? 'border-red-700' : 'border-[#BDBDB4]';
    const idDescricao = `item-${numero}-obs`;

    return (
        <section className={`bg-white border-2 ${borda} rounded-lg p-3 space-y-3`} aria-label={`Item ${numero}: ${nome}`}>
            <div className="flex items-start gap-2.5">
                <span className="w-8 h-8 flex-shrink-0 rounded-md bg-patio-painel flex items-center justify-center font-patio-cond text-[18px] font-bold">
                    {numero}
                </span>
                <div className="flex-1 min-w-0">
                    <p className="text-[17px] font-semibold leading-snug">{nome}</p>
                    {(critico || !obrigatorio) && (
                        <div className="flex gap-1.5 mt-1">
                            {critico && <span className="px-1.5 py-0.5 rounded bg-patio-ink text-patio-amarelo text-[11px] font-bold uppercase tracking-wide">Crítico</span>}
                            {!obrigatorio && <span className="px-1.5 py-0.5 rounded border border-patio-cinza text-patio-cinza text-[11px] font-bold uppercase tracking-wide">Opcional</span>}
                        </div>
                    )}
                </div>
            </div>

            <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label={`Resposta do item ${numero}`}>
                <button
                    type="button"
                    role="radio"
                    aria-checked={ok === true}
                    onClick={() => onResponder(true)}
                    className={`h-14 rounded-md border-2 border-patio-ink font-patio-cond text-[19px] font-bold uppercase flex items-center justify-center gap-2 ${
                        ok === true ? 'bg-patio-ink text-patio-amarelo' : 'bg-white text-patio-ink active:bg-patio-painel'
                    }`}
                >
                    <i className="fa-solid fa-check" aria-hidden="true" /> Conforme
                </button>
                <button
                    type="button"
                    role="radio"
                    aria-checked={ok === false}
                    onClick={() => onResponder(false)}
                    className={`h-14 rounded-md border-2 border-red-700 font-patio-cond text-[19px] font-bold uppercase flex items-center justify-center gap-2 ${
                        ok === false ? 'bg-red-700 text-white' : 'bg-white text-red-700 active:bg-red-50'
                    }`}
                >
                    <i className="fa-solid fa-xmark" aria-hidden="true" /> Não conforme
                </button>
            </div>

            {ok === false && (
                <div>
                    <label htmlFor={idDescricao} className={patio.rotulo}>
                        O que está errado?<span className="text-red-700 ml-0.5" aria-hidden="true">*</span>
                    </label>
                    <textarea
                        id={idDescricao}
                        rows={2}
                        value={descricao}
                        onChange={(e) => onDescrever(e.target.value)}
                        placeholder="Ex.: lanterna traseira esquerda queimada"
                        aria-invalid={faltaDescricao || undefined}
                        className={faltaDescricao ? patio.textoLongoComErro : patio.textoLongo}
                    />
                    {faltaDescricao && <p className={patio.erroDoCampo}>Obrigatório para item não conforme.</p>}
                </div>
            )}

            {foto !== undefined && (
                foto ? (
                    <div className="flex items-center gap-2">
                        <img src={foto} alt={`Foto do item ${numero}`} className="w-16 h-16 object-cover rounded-md border-2 border-patio-ink flex-shrink-0" />
                        <button type="button" onClick={onTirarFoto} className={`${botao('secundario', 'compacto')} flex-1`}>
                            <i className="fa-solid fa-camera-rotate" aria-hidden="true" /> Trocar
                        </button>
                        <button type="button" onClick={onRemoverFoto} className={`${botao('perigo', 'compacto')} flex-1`}>
                            <i className="fa-solid fa-trash" aria-hidden="true" /> Remover
                        </button>
                    </div>
                ) : (
                    <button type="button" onClick={onTirarFoto} className={`${botao('secundario', 'compacto')} w-full border-dashed`}>
                        <i className="fa-solid fa-camera" aria-hidden="true" /> Tirar foto do item
                    </button>
                )
            )}
        </section>
    );
}
