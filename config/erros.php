<?php

/* Registro de erros do servidor, do painel e do app do motorista. */
return [
    'ativo' => (bool) env('ERROS_ATIVO', env('APP_ENV') !== 'testing'),

    // Prazo de guarda. As ocorrências dizem quem usava o sistema; não ficam para sempre.
    'manter_dias' => (int) env('ERROS_MANTER_DIAS', 90),

    // Uma falha em série conta no total, mas não enche o banco.
    'ocorrencias_por_erro' => 50,
    'ocorrencias_por_minuto' => 20,
    'erros_novos_por_hora' => 200,

    // Ocorrências na última hora que deixam o painel de saúde crítico.
    'critico_por_hora' => (int) env('ERROS_CRITICO_POR_HORA', 50),
];
