<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('romaneios:processar-outbox')->everyMinute()->withoutOverlapping();
Schedule::command('romaneios:alertar-pendencias')->everyThirtyMinutes()->withoutOverlapping();

// Alerta diario de preventivas vencidas (8h da manha, hora de SP)
Schedule::command('frota:alertar-preventivas')
    ->dailyAt('08:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->runInBackground();

// Snapshot mensal de depreciacao da frota (dia 1, 03:00, hora de SP)
Schedule::command('frota:calcular-depreciacao')
    ->monthlyOn(1, '03:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->runInBackground();

// Alerta semanal de pneus com sulco critico (segunda, 07:00, hora de SP)
Schedule::command('frota:alertar-pneus')
    ->weeklyOn(1, '07:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->runInBackground();

// Backup (config/backup.php): cópia diária, conferência semanal e aviso de atraso.
// Em segundo plano, para uma cópia demorada não atrasar a entrega dos romaneios.
Schedule::command('backup:executar')
    ->dailyAt('02:30')
    ->timezone('America/Sao_Paulo')
    ->when(fn () => config('backup.ativo'))
    ->withoutOverlapping(600)
    ->runInBackground();

Schedule::command('backup:verificar')
    ->weeklyOn(0, '04:30')
    ->timezone('America/Sao_Paulo')
    ->when(fn () => config('backup.ativo'))
    ->withoutOverlapping(600)
    ->runInBackground();

Schedule::command('backup:vigiar')
    ->dailyAt('09:00')
    ->timezone('America/Sao_Paulo')
    ->when(fn () => config('backup.ativo'))
    ->withoutOverlapping(600);

// Registro de erros: prazo de guarda (config/erros.php).
Schedule::command('erros:limpar')->dailyAt('03:40')->timezone('America/Sao_Paulo')->withoutOverlapping();

// Painel de saúde: por último, para já ver o que rodou neste minuto.
Schedule::command('saude:vigiar')->everyFiveMinutes()->withoutOverlapping(30);
