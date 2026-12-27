import axios from 'axios';
import { useEffect, useRef, useState } from 'react';
import { dataHora, reduzirFoto } from '@/utils/defeitos3d';

const MOMENTOS = { defeito: 'Fotos do defeito', conserto: 'Fotos do conserto' };

/** Fotos do defeito e do conserto: ver, incluir (computador ou câmera do celular) e remover. */
export default function FotosDefeito({ defeito: d, podeTratar, podeRemover, onAlterado }) {
  const [enviando, setEnviando] = useState(null);
  const [erro, setErro] = useState(null);
  const [ampliada, setAmpliada] = useState(null);
  const janela = useRef(null);
  useEffect(() => { setErro(null); setAmpliada(null); }, [d.id]);
  useEffect(() => { if (ampliada && !janela.current?.open) janela.current?.showModal(); }, [ampliada]);

  const incluir = async (momento, arquivos) => {
    setErro(null);
    let feitas = 0;
    try {
      for (const arquivo of arquivos) {
        setEnviando(`${++feitas} de ${arquivos.length}`);
        let blob;
        try { blob = await reduzirFoto(arquivo); } catch { throw new Error(`Não foi possível abrir "${arquivo.name}". Use uma foto JPEG, PNG ou WebP.`); }
        const dados = new FormData();
        dados.append('momento', momento);
        dados.append('foto', blob, 'foto.jpg');
        await axios.post(route('admin.frota.defeitos-3d.fotos.store', d.id), dados);
      }
    } catch (e) {
      const erros = e?.response?.data?.errors;
      setErro(erros ? Object.values(erros).flat().join(' ') : e?.response?.data?.message || (e?.response ? 'Não foi possível enviar a foto.' : e.message));
    } finally {
      setEnviando(null);
      onAlterado();
    }
  };
  const remover = (f) => {
    if (!confirm('Remover esta foto? Ela é apagada e não volta.')) return;
    setErro(null);
    axios.delete(route('admin.frota.defeitos-3d.fotos.destroy', [d.id, f.id]))
      .then(() => { janela.current?.close(); onAlterado(); })
      .catch((e) => { janela.current?.close(); setErro(e?.response?.data?.message || 'Não foi possível remover a foto.'); });
  };

  const fotos = d.fotos ?? [];
  if (!fotos.length && !podeTratar) return null;
  return (
    <section aria-label="Fotos" className="space-y-2">
      {Object.entries(MOMENTOS).map(([momento, titulo]) => {
        const doMomento = fotos.filter((f) => f.momento === momento);
        if (!doMomento.length && !podeTratar) return null;
        return (
          <div key={momento}>
            <div className="flex flex-wrap items-center gap-3">
              <h3 className="text-sm font-medium">{titulo}</h3>
              {podeTratar && (
                <label className={`text-xs font-medium text-rise-700 focus-within:underline ${enviando ? 'opacity-50' : 'cursor-pointer hover:underline'}`}>Incluir foto
                  <input type="file" accept="image/jpeg,image/png,image/webp" multiple disabled={!!enviando} className="sr-only"
                    onChange={(e) => { const lista = [...e.target.files]; e.target.value = ''; if (lista.length) incluir(momento, lista); }} />
                </label>
              )}
            </div>
            {doMomento.length > 0 && (
              <ul className="mt-1 flex flex-wrap gap-2">
                {doMomento.map((f, i) => (
                  <li key={f.id}><button type="button" onClick={() => setAmpliada(f)} className="block overflow-hidden rounded-lg border hover:border-rise-500">
                    <img src={f.url} alt={`${titulo}, ${i + 1} de ${doMomento.length}`} loading="lazy" className="h-24 w-24 object-cover" />
                  </button></li>
                ))}
              </ul>
            )}
          </div>
        );
      })}
      {enviando && <p role="status" className="text-sm text-gray-600">Enviando {enviando}…</p>}
      {erro && <p role="alert" className="text-sm text-red-700">{erro}</p>}
      <dialog ref={janela} onClose={() => setAmpliada(null)} aria-label="Foto ampliada" className="max-h-[95vh] max-w-[95vw] rounded-lg p-0 backdrop:bg-black/70">
        {ampliada && <>
          <img src={ampliada.url} alt={MOMENTOS[ampliada.momento]} className="max-h-[80vh] max-w-full object-contain" />
          <div className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm">
            <span>{dataHora(ampliada.quando)}{ampliada.ator ? ` · ${ampliada.ator}` : ''}</span>
            <span className="flex gap-2">
              {podeRemover && <button type="button" onClick={() => remover(ampliada)} className="rounded border border-red-300 px-3 py-1.5 font-medium text-red-700 hover:bg-red-50">Remover</button>}
              <button type="button" autoFocus onClick={() => janela.current.close()} className="rounded bg-rise-600 px-3 py-1.5 font-medium text-white hover:bg-rise-700">Fechar</button>
            </span>
          </div>
        </>}
      </dialog>
    </section>
  );
}
