<?php

/* Painel de saúde: limites que mudam a situação para atenção ou crítico. */
return [
    'disco_atencao_mb' => (int) env('SAUDE_DISCO_ATENCAO_MB', 5120),
    'disco_critico_mb' => (int) env('SAUDE_DISCO_CRITICO_MB', 1024),

    // Minutos de tolerância antes de considerar uma tarefa agendada atrasada.
    'tarefa_tolerancia_min' => (int) env('SAUDE_TAREFA_TOLERANCIA_MIN', 15),

    // Minutos até considerar que uma tarefa começou e travou.
    'tarefa_maximo_min' => (int) env('SAUDE_TAREFA_MAXIMO_MIN', 180),

    // Minutos parado na fila (envios internos e romaneios aprovados).
    'fila_atraso_min' => (int) env('SAUDE_FILA_ATRASO_MIN', 15),

    // Um problema crítico só vira e-mail se continuar por este tempo (evita alarme falso).
    'confirmar_min' => (int) env('SAUDE_CONFIRMAR_MIN', 10),

    // Enquanto o problema continua, o e-mail se repete neste intervalo.
    'lembrete_horas' => (int) env('SAUDE_LEMBRETE_HORAS', 24),

    // Segredo do endereço /saude/{token}, consultado por um monitor de fora do servidor. Vazio = desligado.
    'token' => env('SAUDE_TOKEN'),
];
