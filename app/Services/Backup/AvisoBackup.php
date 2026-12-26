<?php

namespace App\Services\Backup;

use App\Support\AvisoOperacao;

/** Avisos do backup. */
class AvisoBackup
{
    public function __construct(private readonly AvisoOperacao $aviso)
    {
    }

    /** @param list<string> $linhas */
    public function enviar(string $titulo, array $linhas): void
    {
        $this->aviso->enviar('Backup', $titulo, $linhas,
            'No servidor, "php artisan backup:listar" mostra a situação. O que fazer está em docs/backup-restauracao.md.');
    }
}
