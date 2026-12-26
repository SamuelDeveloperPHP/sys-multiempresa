<?php

/*
 * Backup do banco e dos arquivos enviados pelos usuários.
 * Comandos: backup:executar, backup:listar, backup:verificar, backup:restaurar, backup:vigiar.
 * Passo a passo em docs/backup-restauracao.md.
 */

$lista = fn (string $valor): array => array_values(array_filter(array_map('trim', explode(',', $valor))));

return [
    // Liga as tarefas automáticas. Os comandos manuais funcionam sempre.
    'ativo' => (bool) env('BACKUP_ATIVO', env('APP_ENV') === 'production'),

    // Pasta das cópias. O ideal é um caminho fora da pasta do sistema.
    'pasta' => env('BACKUP_PASTA') ?: storage_path('backups'),

    // Chave gerada por "backup:gerar-chave". Guarde uma cópia FORA do servidor:
    // sem ela as cópias cifradas não abrem.
    'chave' => env('BACKUP_CHAVE'),

    // Conexão copiada (precisa ser MySQL ou MariaDB).
    'conexao' => env('BACKUP_CONEXAO') ?: env('DB_CONNECTION', 'mysql'),

    // Nome gravado na cópia => pasta de origem.
    'arquivos' => [
        'storage/app/private' => storage_path('app/private'),
        'storage/app/public'  => storage_path('app/public'),
        'public/assets/image' => public_path('assets/image'),
    ],

    // Pastas que podem ser geradas de novo (as fotos do catálogo passam de 2 GB).
    'ignorar' => ['storage/app/public/leroy_merlin', 'storage/app/private/livewire-tmp'],

    // Cópia fora do servidor. Vazio = desligada. Só funciona com chave.
    'externo' => ['disco' => env('BACKUP_EXTERNO_DISCO')],

    // Quantas cópias manter: a última de cada dia, semana e mês.
    'manter' => [
        'dias'    => (int) env('BACKUP_MANTER_DIAS', 7),
        'semanas' => (int) env('BACKUP_MANTER_SEMANAS', 4),
        'meses'   => (int) env('BACKUP_MANTER_MESES', 6),
    ],

    // A cópia não começa com menos espaço livre que isto.
    'espaco_minimo_mb' => (int) env('BACKUP_ESPACO_MINIMO_MB', 1024),

    // Banco VAZIO e separado, usado só para ensaiar a restauração. Vazio = confere
    // apenas a integridade dos arquivos da cópia.
    'banco_ensaio' => env('BACKUP_BANCO_ENSAIO'),

    // Prazos do aviso de atraso.
    'atraso_horas' => (int) env('BACKUP_ATRASO_HORAS', 30),
    'verificacao_atraso_dias' => (int) env('BACKUP_VERIFICACAO_ATRASO_DIAS', 9),

    // Quem recebe os avisos. Vazio = FROTA_ALERTAS_EMAIL e, sem ele, os super administradores.
    'avisos_email' => $lista((string) env('BACKUP_AVISOS_EMAIL', '')),
];
