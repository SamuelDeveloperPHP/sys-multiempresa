<?php

return [
    // Prazo padrão para resolver, em horas corridas a partir da chegada do defeito ao sistema.
    // Cada empresa pode trocar em Frota > Defeitos 3D > Prazos.
    'prazos' => ['critica' => 24, 'alta' => 72, 'media' => 168, 'baixa' => 720],

    // E-mails. O defeito crítico avisa a qualquer hora; os outros, só neste horário (São Paulo).
    'avisos' => [
        'inicio' => 7,
        'fim'    => 19,
        'linhas' => 30, // defeitos listados por assunto em cada e-mail
    ],
];
