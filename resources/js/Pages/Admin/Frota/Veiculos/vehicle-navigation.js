export const VEHICLE_AREAS = [
    { id: 'operacao', label: 'Operação', icon: 'fa-truck', description: 'Identificação, vínculo operacional e leituras do veículo.', sections: [
        { id: 'detalhes', label: 'Visão geral', icon: 'fa-circle-info' },
        { id: 'locacoes', label: 'Movimentações e condutores', icon: 'fa-key' },
        { id: 'medicoes', label: 'Hodômetro e horímetro', icon: 'fa-gauge-high' },
    ] },
    { id: 'manutencao', label: 'Manutenção', icon: 'fa-screwdriver-wrench', description: 'Revisões programadas, reparos, defeitos e acompanhamento dos pneus.', sections: [
        { id: 'preventivas', label: 'Preventivas', icon: 'fa-calendar-check' },
        { id: 'corretivas', label: 'Corretivas', icon: 'fa-wrench' },
        { id: 'pneus', label: 'Pneus', icon: 'fa-life-ring' },
        { id: 'defeitos', label: 'Defeitos 3D', icon: 'fa-cube' },
    ] },
    { id: 'custos', label: 'Custos', icon: 'fa-chart-column', description: 'Valores registrados, abastecimentos e evolução patrimonial.', sections: [
        { id: 'custos_resumo', label: 'Resumo de custos', icon: 'fa-chart-pie' },
        { id: 'abastecimentos', label: 'Abastecimentos', icon: 'fa-gas-pump' },
        { id: 'depreciacao', label: 'Depreciação', icon: 'fa-arrow-trend-down' },
    ] },
    { id: 'documentacao', label: 'Documentação', icon: 'fa-folder-open', description: 'Documentos, obrigações, seguros e arquivos do veículo.', sections: [
        { id: 'docs_legais', label: 'Documentos legais', icon: 'fa-file-contract' },
        { id: 'docs_tecnicos', label: 'Documentos técnicos', icon: 'fa-file-lines' },
        { id: 'seguros', label: 'Seguros', icon: 'fa-shield-halved' },
        { id: 'ipvas', label: 'IPVA', icon: 'fa-file-invoice-dollar' },
        { id: 'tacografo', label: 'Tacógrafo', icon: 'fa-stopwatch' },
        { id: 'galeria', label: 'Biblioteca de arquivos', icon: 'fa-images' },
    ] },
];

export function resolveVehicleSection(hash = '') {
    const parts = hash.replace(/^#/, '').split('/');
    const section = parts.at(-1);
    const area = VEHICLE_AREAS.find(a => a.sections.some(s => s.id === section));
    if (area) return { area, section: area.sections.find(s => s.id === section) };
    const requestedArea = VEHICLE_AREAS.find(a => a.id === parts[0]) ?? VEHICLE_AREAS[0];
    return { area: requestedArea, section: requestedArea.sections[0] };
}
