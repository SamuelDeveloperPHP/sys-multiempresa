// resources/js/offline/hooks/useRomaneiosProntos.js
// -----------------------------------------------------------------------------
// Romaneios do motorista lidos do aparelho (listas reativas) + busca
// automática no servidor enquanto o app está aberto, para ele saber de um
// romaneio novo sem precisar tocar em "Atualizar".
//
// A busca roda ao abrir a tela, a cada 2 minutos, ao voltar a internet e ao
// voltar para o app; nunca mais de uma vez a cada 2 minutos (o horário da
// última busca fica no banco local, então vale entre telas e recarregamentos).
// Sem rede ou em modo offline, não busca. Quando aparece romaneio novo para
// aceitar, gera o aviso no celular (ver avisoNoCelular.js).
// -----------------------------------------------------------------------------
import { useEffect } from 'react';
import { useLiveQuery } from 'dexie-react-hooks';
import db, { getMeta } from '../db';
import { downloadRomaneios } from '../repositories/romaneiosRepo';
import { getNetworkStatus } from './useOnlineStatus';
import { romaneiosParaAceitar, romaneiosEmAndamento } from '../romaneiosProntos';
import { avisarRomaneiosNovos } from '../avisoNoCelular';

export const INTERVALO_DA_BUSCA_MS = 2 * 60 * 1000;
let buscaEmAndamento = null;

/** Busca os romaneios no servidor, se houver rede e já tiver passado o intervalo. */
export async function buscarRomaneiosNovos({ forcar = false } = {}) {
    const rede = getNetworkStatus();
    if (rede.forcedOffline || !rede.navigatorOnline) return;
    if (buscaEmAndamento) return buscaEmAndamento;
    if (!forcar) {
        const ultima = Date.parse((await getMeta('romaneios_updated_at')) || 0) || 0;
        if (Date.now() - ultima < INTERVALO_DA_BUSCA_MS) return;
    }
    buscaEmAndamento = downloadRomaneios()
        .catch(() => { /* busca silenciosa: o que está no aparelho continua valendo */ })
        .finally(() => { buscaEmAndamento = null; });
    return buscaEmAndamento;
}

export default function useRomaneiosProntos() {
    const records = useLiveQuery(() => db.romaneios.toArray(), []);
    const receipts = useLiveQuery(() => db.romaneio_recebimentos.toArray(), []);
    const actions = useLiveQuery(() => db.romaneio_acoes.toArray(), []);
    const carregado = !!(records && receipts && actions);
    const pendentes = carregado ? romaneiosParaAceitar(records, receipts, actions) : [];
    const emAndamento = carregado ? romaneiosEmAndamento(records, receipts, actions) : [];

    useEffect(() => {
        buscarRomaneiosNovos();
        const timer = setInterval(() => buscarRomaneiosNovos(), INTERVALO_DA_BUSCA_MS);
        const aoVoltar = () => { if (document.visibilityState === 'visible') buscarRomaneiosNovos(); };
        window.addEventListener('online', aoVoltar);
        document.addEventListener('visibilitychange', aoVoltar);
        return () => {
            clearInterval(timer);
            window.removeEventListener('online', aoVoltar);
            document.removeEventListener('visibilitychange', aoVoltar);
        };
    }, []);

    const chave = pendentes.map((r) => r.id).join(',');
    useEffect(() => {
        if (carregado) avisarRomaneiosNovos(pendentes).catch(() => {});
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [carregado, chave]);

    return { carregado, records: records || [], receipts: receipts || [], actions: actions || [], pendentes, emAndamento };
}
