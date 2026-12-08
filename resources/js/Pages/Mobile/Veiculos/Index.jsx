// resources/js/Pages/Mobile/Veiculos/Index.jsx
// -----------------------------------------------------------------------------
// Lista de veículos — UX portada do legado React Native, visual "Pátio".
//
// PRINCIPAIS DIFERENÇAS DA VERSÃO ANTERIOR:
//   - Lista INICIA VAZIA (não mostra nada até o motorista buscar)
//   - Botão grande "Escanear placa" no topo abre a câmera em tela cheia
//     (também abre direto com ?scan=1, pelo botão "Placa" da barra de baixo)
//   - OCR que lê a placa (antiga ou Mercosul) ou o prefixo XX-NNN / XXX-NNN
//   - Campo de busca read-only que mostra o resultado do scanner
//   - Pull-to-refresh manual (botão "Atualizar")
//
// OFFLINE-FIRST:
//   - Lê SEMPRE do Dexie via veiculosRepo.list()
//   - Sync online via veiculosRepo.syncFromServer() apenas no mount + ao refrescar
// -----------------------------------------------------------------------------

import { useState, useEffect, useCallback, useRef } from 'react';
import { Link, Head } from '@inertiajs/react';
import MobileLayout from '@/Layouts/MobileLayout';
import veiculosRepo from '@/offline/repositories/veiculosRepo';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import QRCodeOCRScanner from '@/Components/Mobile/QRCodeOCRScanner';

export default function VeiculosIndex() {
    const { online } = useOnlineStatus();
    const [searchQuery, setSearchQuery] = useState('');
    const [veiculos, setVeiculos] = useState([]);
    const [total, setTotal] = useState(0);
    const [page, setPage] = useState(0);
    const [hasMore, setHasMore] = useState(false);
    const [loading, setLoading] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const [error, setError] = useState(null);
    const [scannerOpen, setScannerOpen] = useState(false);
    const [scanFeedback, setScanFeedback] = useState(null);
    const searchTimer = useRef(null);

    // ---- Carrega do cache (Dexie) ----
    const loadFromCache = useCallback(async (q = '', p = 0, append = false) => {
        if (!q.trim()) {
            // Lista vazia quando não há busca (UX do legado)
            setVeiculos([]);
            setTotal(0);
            setPage(0);
            setHasMore(false);
            return;
        }
        setLoading(true);
        setError(null);
        try {
            const result = await veiculosRepo.list({ query: q, page: p });
            setVeiculos((prev) => append ? [...prev, ...result.items] : result.items);
            setTotal(result.total);
            setPage(result.page);
            setHasMore(result.hasMore);
        } catch (err) {
            setError(err.message || 'Erro ao carregar do cache.');
        } finally {
            setLoading(false);
        }
    }, []);

    // ---- Sincroniza do servidor (popula Dexie) ----
    const syncNow = useCallback(async () => {
        if (!online) return;
        setSyncing(true);
        try {
            await veiculosRepo.syncFromServer();
        } catch (err) {
            console.warn('[Veiculos] sync falhou:', err.message);
        } finally {
            setSyncing(false);
        }
    }, [online]);

    // ---- Mount: só sincroniza, não exibe lista ainda ----
    useEffect(() => {
        if (online) {
            syncNow();
        }
        // Veio do botão "Placa": abre a câmera e tira o ?scan=1 da URL, para o
        // voltar não reabrir a câmera.
        const url = new URL(window.location.href);
        if (url.searchParams.get('scan') === '1') {
            setScannerOpen(true);
            url.searchParams.delete('scan');
            window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // ---- Busca com debounce 400ms ----
    const handleSearchManual = (text) => {
        setSearchQuery(text);
        if (searchTimer.current) clearTimeout(searchTimer.current);
        searchTimer.current = setTimeout(() => {
            loadFromCache(text, 0, false);
        }, 400);
    };

    // ---- Resultado do Scanner (QR ou OCR) ----
    const handleScannerResult = (text, modeUsed) => {
        const cleaned = String(text || '').trim();
        if (!cleaned) return;
        setSearchQuery(cleaned);
        setScanFeedback({
            text: cleaned,
            mode: modeUsed,
            timestamp: Date.now(),
        });
        loadFromCache(cleaned, 0, false);
        // Feedback some após 4s
        setTimeout(() => setScanFeedback(null), 4000);
    };

    const loadMore = () => {
        if (!loading && hasMore) {
            loadFromCache(searchQuery, page + 1, true);
        }
    };

    const handleRefresh = async () => {
        await syncNow();
        if (searchQuery.trim()) {
            await loadFromCache(searchQuery, 0, false);
        }
    };

    const handleClearSearch = () => {
        setSearchQuery('');
        setVeiculos([]);
        setTotal(0);
        setScanFeedback(null);
    };

    return (
        <MobileLayout header="Veículos">
            <Head title="Veículos - Mobile" />

            <div className="p-4 space-y-4">
                {/* Botão grande de Scanner */}
                <button
                    type="button"
                    onClick={() => setScannerOpen(true)}
                    className="w-full h-[72px] bg-patio-amarelo border-2 border-patio-ink rounded-lg text-patio-ink flex items-center justify-center gap-3 font-patio-cond text-[26px] font-bold uppercase tracking-wide active:scale-[0.98] transition-transform"
                >
                    <i className="fa-solid fa-camera text-[26px]" aria-hidden="true" />
                    Escanear placa
                </button>

                {/* Busca: digitada ou preenchida pelo scanner */}
                <div className="space-y-1.5">
                    <label htmlFor="busca-placa" className="block text-[13px] font-bold uppercase tracking-wider">Ou digite a placa</label>
                    <div className="relative">
                        <i className="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-lg" aria-hidden="true" />
                        <input
                            id="busca-placa"
                            type="text"
                            value={searchQuery}
                            onChange={(e) => handleSearchManual(e.target.value.toUpperCase())}
                            placeholder="Digite a placa"
                            className="w-full h-14 pl-12 pr-12 text-[22px] font-bold tracking-[0.12em] uppercase bg-white border-2 border-patio-ink rounded-lg placeholder:text-[#6B6B64] placeholder:tracking-normal placeholder:font-semibold focus:outline-none focus:ring-4 focus:ring-patio-amarelo"
                            autoCapitalize="characters"
                            autoComplete="off"
                            spellCheck={false}
                        />
                        {searchQuery && (
                            <button
                                type="button"
                                onClick={handleClearSearch}
                                className="absolute right-1.5 top-1/2 -translate-y-1/2 w-11 h-11 flex items-center justify-center rounded-md hover:bg-patio-bg"
                                aria-label="Limpar busca"
                            >
                                <i className="fa-solid fa-xmark text-lg" />
                            </button>
                        )}
                    </div>
                </div>

                {/* Feedback do scanner */}
                {scanFeedback && (
                    <div className="bg-patio-amarelo border-2 border-patio-ink rounded-lg px-3 py-2 text-[14px] flex items-center gap-2">
                        <i className="fa-solid fa-camera" aria-hidden="true" />
                        <span>Lido pela câmera: <strong>{scanFeedback.text}</strong></span>
                    </div>
                )}

                {/* Status bar */}
                {searchQuery && (
                    <div className="flex items-center justify-between">
                        <p className="font-patio-cond text-[18px] font-bold uppercase leading-none">
                            {total === 1 ? '1 veículo encontrado' : `${total} veículos encontrados`}
                        </p>
                        {syncing ? (
                            <span className="text-[13px] text-patio-cinza">
                                <i className="fa-solid fa-rotate fa-spin mr-1" />
                                Sincronizando…
                            </span>
                        ) : online && (
                            <button
                                type="button"
                                onClick={handleRefresh}
                                className="h-10 px-2 text-[14px] font-bold underline"
                            >
                                <i className="fa-solid fa-rotate mr-1" />
                                Atualizar
                            </button>
                        )}
                    </div>
                )}

                {error && (
                    <div className="bg-amber-50 border-2 border-amber-700 text-amber-900 rounded-lg p-3 text-[14px]">
                        <i className="fa-solid fa-triangle-exclamation mr-1" />
                        {error}
                    </div>
                )}

                {/* Estado: vazio inicial (sem busca) */}
                {!searchQuery && !loading && (
                    <div className="text-center py-10 px-4">
                        <i className="fa-solid fa-truck-front text-5xl mb-4 text-patio-claro" aria-hidden="true" />
                        <p className="text-[16px] font-bold">Escaneie ou digite a placa do veículo.</p>
                        <p className="text-[14px] mt-2 text-patio-cinza">
                            A câmera lê a placa (ABC1D23 ou ABC-1234) ou o prefixo da frota (AC-001).
                        </p>
                    </div>
                )}

                {/* Estado: buscando */}
                {searchQuery && loading && veiculos.length === 0 && (
                    <div className="text-center py-12 text-patio-cinza">
                        <i className="fa-solid fa-spinner fa-spin text-2xl mb-2" />
                        <p className="text-[14px]">Buscando…</p>
                    </div>
                )}

                {/* Estado: nada encontrado */}
                {searchQuery && !loading && veiculos.length === 0 && (
                    <div className="p-4 border-2 border-dashed border-[#8A8A82] rounded-lg text-[15px] text-[#45453F]">
                        Nenhum veículo com "{searchQuery}". Confira as letras ou toque em Escanear placa.
                        {!online && (
                            <p className="text-[13px] mt-2 font-semibold text-red-700">
                                Você está offline. Sincronize quando voltar a ter sinal.
                            </p>
                        )}
                    </div>
                )}

                {/* Lista */}
                {veiculos.length > 0 && (
                    <ul className="space-y-2.5">
                        {veiculos.map((v) => (
                            <li key={v.id}>
                                <Link
                                    href={`/mobile/veiculos/${v.id}`}
                                    className="min-h-[76px] flex items-center gap-3.5 bg-white border-2 border-patio-ink rounded-lg px-3.5 py-3 active:bg-patio-amarelo"
                                >
                                    <span className="w-[112px] flex-shrink-0 py-1.5 border-2 border-patio-ink rounded text-center font-patio-cond text-[21px] font-bold tracking-wider truncate">
                                        {v.placa || v.nun_serie_chassi || '—'}
                                    </span>
                                    <span className="flex-1 min-w-0">
                                        <span className="block font-patio-cond text-[20px] font-bold leading-tight truncate">{v.prefixo}</span>
                                        <span className="block text-[14px] text-patio-cinza leading-snug">
                                            {[v.marca, v.modelo].filter(Boolean).join(' ') || '—'}
                                        </span>
                                    </span>
                                    <i className="fa-solid fa-chevron-right" aria-hidden="true" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                {hasMore && (
                    <button
                        type="button"
                        onClick={loadMore}
                        disabled={loading}
                        className="w-full h-12 border-2 border-patio-ink rounded-lg bg-white text-[15px] font-bold"
                    >
                        {loading ? 'Carregando…' : 'Ver mais'}
                    </button>
                )}

                <p className="flex items-start gap-2 text-[13px] text-[#45453F]">
                    <i className="fa-solid fa-circle-info mt-0.5" aria-hidden="true" />
                    A busca funciona sem internet: usa os veículos já salvos no aparelho.
                </p>
            </div>

            {/* Scanner full-screen */}
            <QRCodeOCRScanner
                isOpen={scannerOpen}
                onClose={() => setScannerOpen(false)}
                onResult={handleScannerResult}
            />
        </MobileLayout>
    );
}
