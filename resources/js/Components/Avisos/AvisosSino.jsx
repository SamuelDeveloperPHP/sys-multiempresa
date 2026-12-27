import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import useAvisosDefeitos3D, { atualizarAvisosDefeitos3D } from './useAvisosDefeitos3D';

const quando = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    const min = Math.round((Date.now() - d.getTime()) / 60000);
    if (min < 1) return 'agora';
    if (min < 60) return `há ${min} min`;
    if (min < 24 * 60) return `há ${Math.round(min / 60)} h`;
    return d.toLocaleDateString('pt-BR');
};

/**
 * Sino do topo do painel. Hoje avisa os defeitos 3D novos da empresa/filial ativa
 * para quem tem o módulo Defeitos 3D.
 *
 * Props:
 *   defeitos3d — contagem que veio com a página (null = sem o módulo)
 */
export default function AvisosSino({ defeitos3d = null }) {
    const avisos = useAvisosDefeitos3D(defeitos3d);
    const [aberto, setAberto] = useState(false);
    const caixa = useRef(null);
    const total = avisos?.nao_lidos ?? 0;

    useEffect(() => {
        if (!aberto) return undefined;
        atualizarAvisosDefeitos3D();
        const fora = (e) => { if (!caixa.current?.contains(e.target)) setAberto(false); };
        const esc = (e) => { if (e.key === 'Escape') setAberto(false); };
        document.addEventListener('mousedown', fora);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', fora);
            document.removeEventListener('keydown', esc);
        };
    }, [aberto]);

    const titulo = total > 0 ? `${total} defeito${total > 1 ? 's' : ''} novo${total > 1 ? 's' : ''}` : 'Avisos';

    return (
        <div className="relative" ref={caixa}>
            <button type="button" onClick={() => setAberto((a) => !a)}
                aria-haspopup="true" aria-expanded={aberto} aria-label={titulo} title={titulo}
                className="relative text-gray-500 hover:text-gray-800 hover:bg-gray-100 p-2 rounded-md transition-colors">
                <i className={`${total > 0 ? 'fa-solid' : 'fa-regular'} fa-bell text-[15px]`} />
                {total > 0 && (
                    <span className="absolute -top-0.5 -right-0.5 min-w-[17px] h-[17px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold leading-[17px] text-center">
                        {total > 99 ? '99+' : total}
                    </span>
                )}
            </button>

            {aberto && (
                <div className="absolute right-0 mt-2 w-80 bg-white border border-gray-200 rounded-lg shadow-lg z-50">
                    <div className="px-3 py-2 border-b border-gray-100 text-[12px] font-semibold text-gray-700">Avisos</div>
                    {avisos?.meus_vencidos > 0 && (
                        <Link href={route('admin.frota.defeitos-3d.index', { responsavel: 'eu', vencidos: 1 })} onClick={() => setAberto(false)}
                            className="flex gap-2.5 border-b border-gray-100 px-3 py-2.5 text-[12px] font-semibold text-red-700 hover:bg-gray-50">
                            <i className="fa-solid fa-clock mt-0.5" aria-hidden="true" />
                            {avisos.meus_vencidos === 1 ? '1 defeito sob sua responsabilidade está fora do prazo' : `${avisos.meus_vencidos} defeitos sob sua responsabilidade estão fora do prazo`}
                        </Link>
                    )}
                    {!avisos && (
                        <p className="px-3 py-4 text-[12px] text-gray-500">Nenhum aviso para você.</p>
                    )}
                    {avisos && total === 0 && (
                        <p className="px-3 py-4 text-[12px] text-gray-500">Nenhum defeito novo.</p>
                    )}
                    {avisos && total > 0 && !avisos.ultimos && (
                        <p className="px-3 py-4 text-[12px] text-gray-500"><i className="fa-solid fa-spinner fa-spin mr-1" /> Carregando…</p>
                    )}
                    {avisos && total > 0 && avisos.ultimos && (
                        <ul className="max-h-80 overflow-y-auto divide-y divide-gray-100">
                            {(avisos.ultimos ?? []).map((d) => (
                                <li key={d.id}>
                                    <Link href={route('admin.frota.defeitos-3d.index', { nao_lidos: 1, abrir: d.id })}
                                        onClick={() => setAberto(false)}
                                        className="flex gap-2.5 px-3 py-2.5 hover:bg-gray-50">
                                        <i className="fa-solid fa-cube text-red-500 mt-0.5" />
                                        <span className="min-w-0">
                                            <span className="block text-[12px] text-gray-800 truncate">
                                                <strong>{d.tipo}</strong>{d.peca ? ` · ${d.peca}` : ''}
                                            </span>
                                            <span className="block text-[11px] text-gray-500">
                                                {d.veiculo || 'Veículo'} · {quando(d.registrado_em)}
                                            </span>
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    {avisos && (
                        <Link href={route('admin.frota.defeitos-3d.index', total > 0 ? { nao_lidos: 1 } : {})}
                            onClick={() => setAberto(false)}
                            className="block px-3 py-2 border-t border-gray-100 text-[12px] text-[#1d4ed8] hover:bg-gray-50">
                            {total > 0 ? `Ver ${titulo.toLowerCase()} em Defeitos 3D` : 'Abrir Defeitos 3D'}
                        </Link>
                    )}
                </div>
            )}
        </div>
    );
}
