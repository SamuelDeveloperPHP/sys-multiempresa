import { useEffect, useRef, useState } from 'react';
import { Visualizador3D as Motor } from './motor3d.js';

/**
 * Modelo 3D (GLB) com seleção de peça.
 *
 * Props:
 *   url          — endereço do GLB (rota que confere a empresa)
 *   chave        — só em modelo protegido: endereço da chave ou a CryptoKey guardada no aparelho
 *   defeito      — { parte_nome, ponto_modelo, ponto_local } para mostrar com marcador
 *   destaque     — nome da peça para destacar (sem marcador)
 *   marcadores   — vários defeitos de uma vez: { id, cor, parte_nome, ponto_modelo, ponto_local }[]
 *   escolhidoId  — qual marcador está em destaque
 *   onMarcador   — (id) => void, ao tocar num marcador
 *   selecionavel — deixa tocar/clicar numa peça
 *   onSelecionar — ({ parte_nome, ponto_modelo, ponto_local }) => void
 *   onCarregado  — (partes: string[]) => void
 */
export default function Visualizador3D({
  url, chave = null, defeito = null, destaque = null, marcadores = null, escolhidoId = null, onMarcador, selecionavel = false, onSelecionar, onCarregado, className = 'h-[460px]',
}) {
  const caixa = useRef(null);
  const motor = useRef(null);
  const callbacks = useRef({ onSelecionar, onCarregado, onMarcador });
  const [estado, setEstado] = useState('vazio'); // vazio | carregando | pronto | erro

  callbacks.current = { onSelecionar, onCarregado, onMarcador };

  useEffect(() => {
    let m;
    try {
      m = new Motor(caixa.current, { selecionavel, aoSelecionar: (s) => callbacks.current.onSelecionar?.(s), aoTocarMarcador: (id) => callbacks.current.onMarcador?.(id) });
    } catch {
      setEstado('sem-webgl');
      return undefined;
    }
    motor.current = m;
    return () => { m.destruir(); motor.current = null; };
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => { if (motor.current) motor.current.selecionavel = selecionavel; }, [selecionavel]);

  useEffect(() => {
    const m = motor.current;
    if (!m) return undefined;
    if (!url) { m.limpar(); setEstado('vazio'); return undefined; }

    let vivo = true;
    setEstado('carregando');
    m.carregar(url, chave)
      .then(() => {
        if (!vivo) return;
        setEstado('pronto');
        callbacks.current.onCarregado?.(m.partes());
      })
      .catch(() => { if (vivo) setEstado('erro'); });
    return () => { vivo = false; };
  }, [url]); // eslint-disable-line react-hooks/exhaustive-deps

  // Defeito ou peça em destaque (depois que o modelo carregou).
  const chaveDefeito = defeito ? JSON.stringify([defeito.parte_nome, defeito.ponto_modelo, defeito.ponto_local]) : '';
  const chaveMarcadores = marcadores ? JSON.stringify(marcadores) : '';
  useEffect(() => {
    const m = motor.current;
    if (!m || estado !== 'pronto') return;
    if (marcadores) m.mostrarVarios(marcadores, escolhidoId);
    else if (defeito) m.mostrarDefeito(defeito);
    else if (destaque) { m.limparMarcadores(); m.destacarParte(destaque, true); }
  }, [estado, chaveDefeito, destaque, chaveMarcadores, escolhidoId]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <div className={`relative overflow-hidden rounded-lg border bg-gradient-to-b from-slate-100 to-slate-300 ${className}`}>
      <div ref={caixa} className="absolute inset-0" />
      {estado !== 'pronto' && (
        <div className="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-slate-600 pointer-events-none">
          {estado === 'carregando' && <span><i className="fa-solid fa-spinner fa-spin mr-2" />Carregando o modelo 3D…</span>}
          {estado === 'erro' && <span className="text-red-700">Não foi possível abrir o modelo 3D.</span>}
          {estado === 'sem-webgl' && <span className="text-red-700">Este navegador não mostra 3D (WebGL desligado).</span>}
          {estado === 'vazio' && <span>Sem modelo 3D para mostrar.</span>}
        </div>
      )}
      {estado === 'pronto' && (
        <div className="absolute bottom-2 left-2 rounded bg-white/80 px-2 py-1 text-[11px] text-slate-600 pointer-events-none">
          Arraste para girar · role para aproximar{selecionavel ? ' · toque na peça' : ''}{marcadores?.length ? ' · toque num ponto' : ''}
        </div>
      )}
      {estado === 'pronto' && (
        <button type="button" onClick={() => motor.current?.enquadrar()} title="Ver o modelo inteiro"
          className="absolute top-2 right-2 rounded bg-white/90 px-2 py-1 text-xs text-slate-700 shadow hover:bg-white">
          <i className="fa-solid fa-expand" />
        </button>
      )}
    </div>
  );
}
