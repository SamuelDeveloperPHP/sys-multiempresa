<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\AvisoBackup;
use App\Services\Backup\ServicoBackup;
use Illuminate\Console\Command;

/** Avisa quando não há cópia recente, mesmo que nenhuma execução tenha dado erro. */
class VigiarBackup extends Command
{
    protected $signature = 'backup:vigiar {--sem-aviso : só mostra, sem e-mail}';

    protected $description = 'Avisa se a cópia de segurança está atrasada';

    public function handle(ServicoBackup $backup, AvisoBackup $aviso): int
    {
        $problemas = $backup->pendencias();
        if (! $problemas) {
            $this->info('Backup em dia.');

            return self::SUCCESS;
        }
        foreach ($problemas as $problema) {
            $this->error($problema);
        }
        if (! $this->option('sem-aviso')) {
            $aviso->enviar('O backup está atrasado', $problemas);
        }

        return self::FAILURE;
    }
}
