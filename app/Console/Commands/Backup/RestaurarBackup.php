<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\ServicoBackup;
use Illuminate\Console\Command;

/** Restaura em destino vazio. Nunca grava no banco nem nas pastas em uso. */
class RestaurarBackup extends Command
{
    protected $signature = 'backup:restaurar {copia? : a mais nova, se vazio}
                            {--banco= : banco VAZIO que recebe os dados}
                            {--pasta= : pasta VAZIA que recebe os arquivos}
                            {--externo : usa a cópia externa}';

    protected $description = 'Restaura a cópia de segurança em um banco e/ou pasta vazios';

    public function handle(ServicoBackup $backup): int
    {
        if (! $this->option('banco') && ! $this->option('pasta')) {
            $this->error('Informe --banco= e/ou --pasta= (destinos vazios).');

            return self::INVALID;
        }
        try {
            $r = $backup->restaurar($this->argument('copia'), $this->option('banco') ?: null, $this->option('pasta') ?: null, (bool) $this->option('externo'));
        } catch (\Throwable $e) {
            report($e);
            $this->error($backup->mensagem($e));

            return self::FAILURE;
        }
        $this->info("Cópia {$r['id']} restaurada. Confira os dados antes de apontar o sistema para ela (docs/backup-restauracao.md).");

        return self::SUCCESS;
    }
}
