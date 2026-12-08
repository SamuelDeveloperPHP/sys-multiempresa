<?php

// CO2 de combustão direta. Base técnica identificada, não rotulada como
// ferramenta GHG Protocol mais recente nem como inventário de todos os GEE.
return [
    'fonte_fatores' => 'https://sudema.pb.gov.br/qualidade-do-ambiente/inventario_de_emissoes_por_veiculos_rodoviarios_2013.pdf',
    'referencia_fatores' => 'MMA — Inventário rodoviário 2013, tabela 9; componentes puros (kg CO₂/L)',
    'fontes_mistura' => [
        'https://www.gov.br/anp/pt-br/assuntos/producao-e-fornecimento-de-biocombustiveis/biodiesel',
        'https://www.gov.br/anp/pt-br/canais_atendimento/imprensa/noticias-comunicados/revendedores-de-combustiveis-anp-divulga-orientacoes-devido-a-chegada-do-e30-e-b15',
        'https://www.gov.br/anp/pt-br/canais_atendimento/imprensa/noticias-comunicados/e32-gasolina-com-32-de-etanol-passa-a-valer-temporariamente-a-partir-de-amanha-1-8',
    ],
    // O app de campo grava o NOME escolhido numa lista fechada
    // (Pages/Mobile/Veiculos/Abastecimento/Create.jsx). Só esses nomes exatos
    // são traduzidos para o catálogo; texto livre continua sem fator.
    'nomes_do_app' => [
        'gasolina' => 'Gasolina comum',
        'etanol' => 'Etanol hidratado',
    ],
    // Não é combustível: fica fora do consumo e do CO₂ de combustão.
    'nao_combustiveis' => ['arla 32'],
    'perfis' => [
        'diesel' => ['label' => 'Diesel rodoviário — mistura ANP', 'periodos' => [
            ['inicio' => '2023-04-01', 'fim' => '2024-02-29', 'fracao' => .12],
            ['inicio' => '2024-03-01', 'fim' => '2025-07-31', 'fracao' => .14],
            ['inicio' => '2025-08-01', 'fim' => null, 'fracao' => .15],
        ]],
        'gasolina' => ['label' => 'Gasolina comum/aditivada — mistura ANP', 'periodos' => [
            ['inicio' => '2024-01-01', 'fim' => '2025-07-31', 'fracao' => .27],
            ['inicio' => '2025-08-01', 'fim' => '2026-07-31', 'fracao' => .30],
            // 180 dias a partir de 01/08/2026. Não presume prorrogação.
            ['inicio' => '2026-08-01', 'fim' => '2027-01-27', 'fracao' => .32],
        ]],
        'premium' => ['label' => 'Gasolina premium E25', 'periodos' => [['inicio' => '2024-01-01', 'fim' => null, 'fracao' => .25]]],
        'etanol' => ['label' => 'Etanol hidratado', 'periodos' => [['inicio' => null, 'fim' => null, 'fracao' => 1.0]]],
        'biodiesel' => ['label' => 'Biodiesel puro B100', 'periodos' => [['inicio' => null, 'fim' => null, 'fracao' => 1.0]]],
    ],
];
