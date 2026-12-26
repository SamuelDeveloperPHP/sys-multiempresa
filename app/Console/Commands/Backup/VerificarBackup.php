<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\AvisoBackup;
use App\Services\Backup\ServicoBackup;
use Illuminate\Console\Command;

/** Abre a cópia inteira e, com BACKUP_BANCO_ENSAIO, restaura e compara tabela por tabela. */
class VerificarBackup extends Command
{
    protected $signature = 'backup:verificar {copia? : a mais nova, se vazio} {--externo : confere a cópia externa} {--sem-aviso : não envia e-mail se algo falhar}';

    protected $description = 'Confere se a cópia de segurança abre e restaura';

    public function handle(ServicoBackup $backup, AvisoBackup $aviso): int
    {
        try {
            $r = $backup->verificar($this->argument('copia'), (bool) $this->option('externo'));
        } catch (\Throwable $e) {
            report($e);
            $this->error($backup->mensagem($e));
            if (! $this->option('sem-aviso')) {
                $aviso->enviar('A conferência do backup FALHOU', ['A cópia pode não servir para restaurar: '.$backup->mensagem($e)]);
            }

            return self::FAILURE;
        }
        $this->info("Cópia {$r['id']} conferida: {$r['objetos']} conteúdos íntegros. ".($r['ensaio']
            ? 'Banco restaurado no ensaio, igual ao original em todas as tabelas.'
            : 'Banco íntegro, mas NÃO restaurado (BACKUP_BANCO_ENSAIO vazio).'));

        return self::SUCCESS;
    }
}
