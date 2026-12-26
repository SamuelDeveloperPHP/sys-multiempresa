<?php

namespace App\Console\Commands\Saude;

use App\Services\Saude\PainelSaude;
use App\Services\Saude\RegistroTarefas;
use App\Services\Saude\VigiaSaude;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;

class VigiarSaude extends Command
{
    protected $signature = 'saude:vigiar {--sem-aviso : só mostra, sem e-mail}';

    protected $description = 'Verifica a saúde do sistema e avisa o que é crítico';

    public function handle(VigiaSaude $vigia, RegistroTarefas $registro, Schedule $agenda): int
    {
        $registro->conhecer($agenda);
        $itens = $vigia->vigiar(! $this->option('sem-aviso'));

        $this->table(['Verificação', 'Situação', 'Resumo'], array_map(fn ($i) => [$i['titulo'], $i['situacao'], $i['resumo']], $itens));
        $this->line('Situação geral: '.PainelSaude::pior($itens));

        // Problema encontrado não é falha desta tarefa: ela cumpriu o papel dela.
        return self::SUCCESS;
    }
}
