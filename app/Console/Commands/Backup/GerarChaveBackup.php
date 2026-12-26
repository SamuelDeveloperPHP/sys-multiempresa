<?php

namespace App\Console\Commands\Backup;

use Illuminate\Console\Command;

/** Só mostra a chave: quem opera decide onde guardar. */
class GerarChaveBackup extends Command
{
    protected $signature = 'backup:gerar-chave';

    protected $description = 'Gera uma chave para BACKUP_CHAVE';

    public function handle(): int
    {
        $this->line('BACKUP_CHAVE='.base64_encode(random_bytes(32)));
        $this->warn('Coloque no .env e guarde uma cópia FORA do servidor. Sem ela, as cópias cifradas não abrem.');

        return self::SUCCESS;
    }
}
