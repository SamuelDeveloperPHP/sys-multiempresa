<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\AvisoBackup;
use App\Services\Backup\ServicoBackup;
use Illuminate\Console\Command;

/** Copia o banco e os arquivos, manda a cópia externa e limpa as antigas. */
class ExecutarBackup extends Command
{
    protected $signature = 'backup:executar {--sem-aviso : não envia e-mail se algo falhar}';

    protected $description = 'Faz a cópia de segurança do banco e dos arquivos';

    public function handle(ServicoBackup $backup, AvisoBackup $aviso): int
    {
        try {
            $feito = $backup->executar();
        } catch (\Throwable $e) {
            report($e);
            $this->error($backup->mensagem($e));
            if (! $this->option('sem-aviso')) {
                $aviso->enviar('O backup FALHOU', ['A cópia de segurança não foi feita: '.$backup->mensagem($e)]);
            }

            return self::FAILURE;
        }

        $r = $feito['resumo'];
        $this->info(sprintf('Cópia %s pronta em %d s: %d tabelas, %d linhas, %d arquivos (%.1f MB).%s',
            $feito['id'], $r['duracao_segundos'], $r['tabelas'], $r['linhas'], $r['arquivos'], $r['arquivos_bytes'] / 1048576,
            $r['chave'] ? '' : ' SEM cifra (BACKUP_CHAVE vazia).'));
        $this->line('Cópia externa: '.$feito['externo']);
        foreach ($feito['avisos'] as $texto) {
            $this->warn($texto);
        }
        // Avisos da própria cópia (tabela fora do InnoDB, por exemplo) não viram e-mail diário.
        $graves = array_values(array_diff($feito['avisos'], $r['avisos']));
        if ($graves && ! $this->option('sem-aviso')) {
            $aviso->enviar('Backup feito, mas com problema', $graves);
        }

        return $graves ? self::FAILURE : self::SUCCESS;
    }
}
