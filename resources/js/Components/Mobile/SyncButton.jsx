// resources/js/Components/Mobile/SyncButton.jsx
// -----------------------------------------------------------------------------
// Botão "Sincronizar agora" que mostra:
//   - badge com nº de itens pendentes
//   - ícone girando enquanto sincroniza
//   - barra de progresso (durante sync)
//   - toast de resultado ao final
// -----------------------------------------------------------------------------

import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import useSyncStatus from '@/offline/hooks/useSyncStatus';
import useOnlineStatus from '@/offline/hooks/useOnlineStatus';
import useOpenCycles from '@/offline/hooks/useOpenCycles';
import ConflitosSincronizacao from '@/Components/Mobile/ConflitosSincronizacao';
import { confirmDialog, toast } from '@/utils/dialogs';

// Rótulos amigáveis das tabelas da fila
const TABLE_LABELS = {
    abastecimentos: 'Abastecimento',
    diario_bordo: 'Diário de Bordo',
    checklist_servicos: 'Checklist',
    checklist_execucoes: 'Checklist',
    defeitos_3d: 'Defeito 3D',
    defeitos_3d_fotos: 'Foto do defeito',
};

export default function SyncButton({ compact = false }) {
    const {
        ready, pendingCount, failedCount, rejectedCount, rejectedItems, conflictItems,
        syncing, progress, lastResult, sync, lastSyncAt,
        retryRejected, discardRejected, resolverConflito,
    } = useSyncStatus();
    const { online } = useOnlineStatus();
    const { auth } = usePage().props;
    const { openDiario } = useOpenCycles(auth?.user?.id);
    const [showResult, setShowResult] = useState(false);
    const [showRejected, setShowRejected] = useState(false);
    const [decidindo, setDecidindo] = useState(false);

    const handleDiscard = async (item) => {
        const label = TABLE_LABELS[item.table] || item.table;
        const ok = await confirmDialog({
            title: `Descartar ${label}?`,
            text: 'Este registro não será enviado ao servidor.',
            icon: 'warning',
            confirmText: 'Descartar',
            danger: true,
        });
        if (ok) await discardRejected(item.id);
    };

    // Regra operacional da frota: o DIÁRIO DE BORDO tem abertura e encerramento.
    // Ao enviar com diário aberto, lembra o usuário — pode ser legítimo
    // (sync no meio do turno), então confirma em vez de bloquear.
    // (Checklist não tem mais ciclo — cadastro único desde 2026-07-08.)
    const confirmarCiclosAbertos = async () => {
        if (!openDiario) return true;
        return await confirmDialog({
            title: 'Você tem um diário em aberto',
            text: `Diário de Bordo aberto — veículo ${openDiario.prefixo}. Todo diário precisa de abertura e encerramento. Se o turno já terminou, feche o diário antes de enviar.`,
            icon: 'warning',
            confirmText: 'Enviar mesmo assim',
            cancelText: 'Voltar',
        });
    };

    const handleSync = async () => {
        // Só falta decidir: reenviar não adianta, abre a decisão (funciona sem rede).
        if (hasConflict && !hasPending) {
            setDecidindo(true);
            return;
        }
        if (!online) {
            toast('Você está offline. Conecte-se para sincronizar.', 'warning');
            return;
        }
        // Confirmação de ciclo aberto só é relevante quando há algo a ENVIAR.
        if (pendingCount > 0 && !(await confirmarCiclosAbertos())) return;
        // sync() agora ENVIA a fila (se houver) e BAIXA os dados atualizados.
        const res = await sync();
        if (!res) return;
        if (res.conflicts) setDecidindo(true);
        const nadaEnviado = (res.sent ?? 0) === 0 && (res.failed ?? 0) === 0
            && (res.rejected ?? 0) === 0 && !res.conflicts && !res.aborted;
        if (nadaEnviado) {
            // Foi um refresh puro (não havia pendências) — feedback claro.
            toast('Dados atualizados.', 'success');
        } else {
            setShowResult(true);
            setTimeout(() => setShowResult(false), 4000);
        }
    };

    const hasPending = pendingCount > 0;
    const hasFailed = failedCount > 0;
    const hasRejected = rejectedCount > 0;
    const conflictCount = conflictItems.length;
    const hasConflict = conflictCount > 0;
    const aResolver = pendingCount + rejectedCount + conflictCount;

    const buttonColor = !online && !hasConflict
        ? 'bg-gray-300 cursor-not-allowed text-gray-500'
        : (hasFailed || hasRejected || hasConflict)
            ? 'bg-red-600 hover:bg-red-700 text-white'
            : hasPending
                ? 'bg-amber-500 hover:bg-amber-600 text-white'
                : 'bg-emerald-600 hover:bg-emerald-700 text-white';

    // Overlay que BLOQUEIA a tela durante o envio (evita navegação/toques no
    // meio da sincronização); as listas são reativas e refletem o resultado
    // assim que o overlay sai.
    const syncOverlay = syncing ? (
        <div className="fixed inset-0 z-[80] bg-black/50 flex items-center justify-center">
            <div className="bg-white rounded-2xl px-6 py-5 flex flex-col items-center gap-3 shadow-xl mx-6 w-64">
                <i className="fa-solid fa-cloud-arrow-up text-3xl text-[#557bbb] animate-pulse" />
                <p className="text-sm font-semibold text-gray-800">Enviando dados…</p>
                <div className="w-full h-2 bg-gray-100 rounded-full overflow-hidden">
                    <div className="h-full bg-[#557bbb] rounded-full transition-all"
                        style={{ width: `${progress.percent || 0}%` }} />
                </div>
                <p className="text-[11px] text-gray-500 text-center">{progress.message || `${progress.percent || 0}%`}</p>
            </div>
        </div>
    ) : null;

    const decisao = decidindo && hasConflict ? (
        <ConflitosSincronizacao
            itens={conflictItems}
            resolver={resolverConflito}
            onFechar={() => setDecidindo(false)}
            onConcluir={() => {
                setDecidindo(false);
                if (online) sync().then((res) => { if (res?.conflicts) setDecidindo(true); });
                else toast('Decisão guardada. Envie quando tiver internet.', 'success');
            }}
        />
    ) : null;

    if (compact) {
        return (
            <>
            {syncOverlay}
            {decisao}
            <button
                onClick={handleSync}
                disabled={syncing || (!online && !hasConflict)}
                title={
                    syncing ? 'Sincronizando…' :
                    hasConflict ? `${conflictCount} registro(s) para você decidir` :
                    !online ? 'Você está offline' :
                    !ready ? 'Verificando sincronização…' :
                    hasRejected ? `${rejectedCount} registro(s) rejeitado(s) — abra a sincronização` :
                    hasPending ? `${pendingCount} item(ns) pendente(s)` :
                    'Tudo sincronizado'
                }
                aria-label="Sincronizar"
                className={`relative w-11 h-11 flex items-center justify-center rounded-md transition-colors ${buttonColor}`}
            >
                {/* Spinner animado enquanto envia (feedback claro de progresso) */}
                <i className={`fa-solid ${syncing ? 'fa-spinner fa-spin' : 'fa-cloud-arrow-up'} text-lg`} />
                {aResolver > 0 && !syncing && (
                    <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center">
                        {aResolver > 99 ? '99+' : aResolver}
                    </span>
                )}
            </button>
            </>
        );
    }

    return (
        <div className="flex flex-col gap-1 w-full">
            {syncOverlay}
            {decisao}
            <button
                onClick={handleSync}
                disabled={syncing || (!online && !hasConflict)}
                className={`flex items-center justify-center gap-2 px-4 py-3.5 rounded-xl font-semibold text-base transition-colors ${buttonColor}`}
            >
                {syncing ? (
                    <>
                        <i className="fa-solid fa-spinner fa-spin text-lg" />
                        <span>Enviando… {progress.percent}%</span>
                    </>
                ) : (
                    <>
                        <i className="fa-solid fa-cloud-arrow-up text-lg" />
                        <span>
                            {!ready ? 'Verificando…'
                                : hasConflict && !hasPending ? `Decidir (${conflictCount})`
                                : (hasPending || hasRejected)
                                    ? `Enviar dados (${pendingCount + rejectedCount})`
                                    : 'Tudo sincronizado'}
                        </span>
                    </>
                )}
            </button>

            {syncing && progress.message && (
                <div className="text-[11px] text-gray-500 text-center">{progress.message}</div>
            )}

            {showResult && lastResult && !syncing && (
                <div className={`text-[11px] text-center px-2 py-1 rounded ${
                    (lastResult.failed > 0 || lastResult.rejected > 0)
                        ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700'
                }`}>
                    {lastResult.sent} enviado(s)
                    {lastResult.failed > 0 ? `, ${lastResult.failed} falharam` : ''}
                    {lastResult.rejected > 0 ? `, ${lastResult.rejected} rejeitado(s)` : ''}
                    {lastResult.conflicts > 0 ? `, ${lastResult.conflicts} para você decidir` : ''}
                    {lastResult.aborted ? ' — sessão expirada' : ''}
                </div>
            )}

            {!syncing && lastSyncAt && (
                <div className="text-[10px] text-gray-400 text-center">
                    Última sinc: {new Date(lastSyncAt).toLocaleString('pt-BR')}
                </div>
            )}

            {/* Mudaram no sistema antes de a alteração chegar: o motorista escolhe o valor */}
            {hasConflict && !syncing && (
                <button
                    type="button"
                    onClick={() => setDecidindo(true)}
                    className="w-full min-h-[44px] flex items-center justify-between gap-2 text-left bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-[13px] font-semibold text-red-800"
                >
                    <span>{conflictCount === 1 ? '1 registro mudou no sistema. Decida qual valor vale.' : `${conflictCount} registros mudaram no sistema. Decida quais valores valem.`}</span>
                    <i className="fa-solid fa-chevron-right" aria-hidden="true" />
                </button>
            )}

            {/* Rejeitados pelo servidor (erro permanente): triagem manual */}
            {hasRejected && !syncing && (
                <div className="bg-red-50 border border-red-200 rounded-lg p-2 space-y-2">
                    <button
                        type="button"
                        onClick={() => setShowRejected((v) => !v)}
                        className="w-full flex items-center justify-between text-[11px] font-semibold text-red-700"
                    >
                        <span>
                            <i className="fa-solid fa-circle-exclamation mr-1" />
                            {rejectedCount} registro(s) rejeitado(s) pelo servidor
                        </span>
                        <i className={`fa-solid fa-chevron-${showRejected ? 'up' : 'down'}`} />
                    </button>

                    {showRejected && rejectedItems.map((item) => (
                        <div key={item.id} className="bg-white rounded-md border border-red-100 p-2">
                            <p className="text-[11px] font-semibold text-gray-800">
                                {TABLE_LABELS[item.table] || item.table}
                                <span className="ml-1 font-normal text-gray-400">
                                    ({item.op === 'create' ? 'novo' : item.op === 'update' ? 'edição' : 'exclusão'})
                                </span>
                            </p>
                            {item.last_error && (
                                <p className="text-[10px] text-red-600 mt-0.5 break-words">{item.last_error}</p>
                            )}
                            <div className="flex gap-2 mt-1.5">
                                <button
                                    type="button"
                                    onClick={() => retryRejected(item.id)}
                                    className="flex-1 py-1 bg-amber-100 text-amber-800 rounded text-[10px] font-medium"
                                >
                                    <i className="fa-solid fa-rotate-right mr-1" /> Tentar novamente
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleDiscard(item)}
                                    className="flex-1 py-1 bg-red-100 text-red-700 rounded text-[10px] font-medium"
                                >
                                    <i className="fa-solid fa-trash-can mr-1" /> Descartar
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}
