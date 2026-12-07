// Mesmos períodos publicados pelo backend; a data é a do abastecimento.
export function emissaoCombustivel(combustivel, quantidade, data) {
    const dia = String(data ?? '').slice(0, 10);
    const periodo = combustivel?.periodos_emissao?.find(p => (!p.inicio || dia >= p.inicio) && (!p.fim || dia <= p.fim));
    const fracao = periodo?.fracao ?? (!combustivel?.perfil_emissao ? Number(combustivel?.perc_biogenico) : null);
    const ff = Number(combustivel?.fator_fossil);
    const fb = Number(combustivel?.fator_biogenico);
    if (!combustivel || fracao == null || (fracao < 1 && !(ff > 0)) || (fracao > 0 && !(fb > 0))) return null;
    const litros = Number(quantidade) || 0;
    if (!Number.isFinite(litros) || litros < 0) return null;
    return { fossil: litros * (1 - fracao) * ff, bio: litros * fracao * fb, fracao };
}

export function dataHoraLocal() {
    const agora = new Date();
    return new Date(agora.getTime() - agora.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}
