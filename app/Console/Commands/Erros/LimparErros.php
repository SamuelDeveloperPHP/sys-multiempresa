<?php

namespace App\Console\Commands\Erros;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LimparErros extends Command
{
    protected $signature = 'erros:limpar';

    protected $description = 'Apaga do registro de erros o que passou do prazo de guarda';

    public function handle(): int
    {
        $limite = now()->subDays(max(1, (int) config('erros.manter_dias')));
        $ocorrencias = DB::table('sistema_erro_ocorrencias')->where('ocorrido_em', '<', $limite)->delete();
        $erros = DB::table('sistema_erros')->where('ultimo_em', '<', $limite)->delete();
        $this->info("Apagados: {$erros} erro(s) e {$ocorrencias} ocorrência(s).");

        return self::SUCCESS;
    }
}
