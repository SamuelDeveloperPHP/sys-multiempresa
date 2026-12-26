<?php

namespace App\Console\Commands\Backup;

use App\Services\Backup\RepositorioBackup;
use App\Services\Backup\ServicoBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Mostra as cópias guardadas e a situação da última execução e da última conferência. */
class ListarBackups extends Command
{
    protected $signature = 'backup:listar {--externo : lista a cópia externa}';

    protected $description = 'Lista as cópias de segurança';

    public function handle(ServicoBackup $backup): int
    {
        $repositorio = $this->option('externo') ? RepositorioBackup::externo() : RepositorioBackup::local();
        if (! $repositorio) {
            $this->error('A cópia externa não está configurada (BACKUP_EXTERNO_DISCO).');

            return self::FAILURE;
        }
        $this->table(['Cópia', 'Feita em (Brasília)', 'Tabelas', 'Linhas', 'Arquivos', 'Tamanho dos arquivos', 'Cifrada'], array_map(fn ($r) => [
            $r['id'], RepositorioBackup::dataLegivel($r['id']), $r['tabelas'], $r['linhas'], $r['arquivos'], round($r['arquivos_bytes'] / 1048576, 1).' MB', $r['chave'] ? 'sim' : 'não',
        ], $repositorio->copias()));
        foreach (['execucao' => 'Última execução', 'verificacao' => 'Última conferência'] as $tipo => $titulo) {
            $estado = $backup->estado()[$tipo] ?? null;
            $this->line("{$titulo}: ".(! $estado ? 'nunca' : Carbon::parse($estado['inicio'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i').($estado['ok'] ? ' ok' : ' FALHOU: '.$estado['erro'])));
        }

        return self::SUCCESS;
    }
}
