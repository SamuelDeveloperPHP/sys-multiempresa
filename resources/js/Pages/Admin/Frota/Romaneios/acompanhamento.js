// resources/js/Pages/Admin/Frota/Romaneios/acompanhamento.js
// -----------------------------------------------------------------------------
// Regras puras do acompanhamento do romaneio no painel: em que pé está o
// aceite do motorista (disponibilizado, aberto, aceito) e o nome legível de
// cada evento do histórico. Sem React, para poder testar.
// -----------------------------------------------------------------------------

const EVENTOS = {
    rascunho_criado: 'Rascunho criado',
    salvar: 'Rascunho salvo',
    submeter: 'Enviado para aprovação',
    aprovar: 'Aprovado',
    devolver: 'Devolvido para correção',
    revisar: 'Nova revisão criada',
    cancelar: 'Cancelado',
    disponibilizado: 'Disponibilizado ao motorista',
    entrega_obsoleta: 'Entrega ao motorista cancelada: a versão ou a movimentação mudou',
    visualizado: 'Aberto pelo motorista',
    recebimento_confirmado: 'Aceito pelo motorista',
    iniciar: 'Execução iniciada pelo motorista',
    conferir: 'Conferência na entrega registrada',
    concluir: 'Execução concluída pelo motorista',
    sla_aprovacao: 'Prazo de aprovação excedido',
    sla_recebimento: 'Prazo de aceite excedido',
};

/** Nome do evento para o histórico; o código cru se for um tipo novo. */
export const rotuloDoEvento = (tipo) => EVENTOS[tipo] || tipo;

/** Eventos que merecem destaque no histórico (marcos do motorista). */
export const eventoDoMotorista = (tipo) => ['recebimento_confirmado', 'iniciar', 'conferir', 'concluir'].includes(tipo);

/**
 * Situação do aceite de uma versão:
 *   'aceito'        o motorista aceitou (recibo no servidor);
 *   'aguardando'    abriu e ainda não aceitou;
 *   'nao_aberto'    disponibilizado, ainda não abriu;
 *   'nao_entregue'  ainda não chegou ao motorista.
 */
export function situacaoDoAceite(versao, entrega) {
    const recibo = (versao?.recebimentos || [])[0];
    const base = {
        disponibilizadoEm: entrega?.disponibilizado_em || null,
        abertoEm: entrega?.visualizado_em || null,
        motoristaId: recibo?.user_id ?? entrega?.user_id ?? null,
    };
    if (recibo) return { ...base, tipo: 'aceito', aceitoEm: recibo.recebido_em };
    if (!entrega) return { ...base, tipo: 'nao_entregue' };
    return { ...base, tipo: entrega.visualizado_em ? 'aguardando' : 'nao_aberto' };
}

/** "há 5 min", "há 2 h 10 min", "há 3 dias" desde a data até agora. */
export function haQuantoTempo(iso, agora = Date.now()) {
    const t = Date.parse(iso || '');
    if (Number.isNaN(t)) return '';
    const min = Math.max(0, Math.floor((agora - t) / 60000));
    if (min < 1) return 'agora há pouco';
    if (min < 60) return `há ${min} min`;
    const h = Math.floor(min / 60);
    if (h < 24) return `há ${h} h${min % 60 ? ` ${min % 60} min` : ''}`;
    const d = Math.floor(h / 24);
    return `há ${d} ${d === 1 ? 'dia' : 'dias'}`;
}

/** Data e hora no formato brasileiro; vazio se não houver. */
export function dataHora(iso) {
    const d = iso ? new Date(iso) : null;
    return d && !Number.isNaN(d.getTime())
        ? d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
        : '';
}
