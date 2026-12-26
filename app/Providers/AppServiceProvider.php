<?php

namespace App\Providers;

use App\Http\Middleware\ModuleAccess;
use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Frota\VeiculoChecklistServico;
use App\Models\Frota\VeiculoDiarioBordo;
use App\Policies\Frota\VeiculoAbastecimentoPolicy;
use App\Policies\Frota\VeiculoChecklistServicoPolicy;
use App\Policies\Frota\VeiculoDiarioBordoPolicy;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Uma instância só: é ela que impede o registro de erros de registrar a própria falha.
        $this->app->singleton(\App\Services\Erros\RegistroErros::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
        \Illuminate\Support\Facades\Event::listen('eloquent.booted: *', function ($event, $models) {
            $model = $models[0] ?? null;
            if ($model instanceof \Illuminate\Database\Eloquent\Model && config('operational_context.'.$model->getTable())) {
                $model::addGlobalScope(new \App\Models\Scopes\OperationalScope());
            }
        });
        foreach (['saving', 'deleting'] as $operation) {
            \Illuminate\Support\Facades\Event::listen('eloquent.'.$operation.': *', function ($event, $models) use ($operation) {
                if (($models[0] ?? null) instanceof \Illuminate\Database\Eloquent\Model) \App\Support\OperationalContext::guard($models[0], $operation === 'deleting');
            });
        }
        foreach (['created', 'updated', 'deleted'] as $event) {
            \Illuminate\Support\Facades\Event::listen("eloquent.{$event}: *", [\App\Support\AuditRecorder::class, 'modelChanged']);
        }
        foreach ([
            \Illuminate\Console\Events\ScheduledTaskStarting::class => 'iniciou',
            \Illuminate\Console\Events\ScheduledTaskFinished::class => 'terminou',
            \Illuminate\Console\Events\ScheduledBackgroundTaskFinished::class => 'terminouEmSegundoPlano',
            \Illuminate\Console\Events\ScheduledTaskFailed::class => 'falhou',
        ] as $evento => $metodo) {
            \Illuminate\Support\Facades\Event::listen($evento, [\App\Services\Saude\RegistroTarefas::class, $metodo]);
        }
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, [\App\Services\Erros\RegistroErros::class, 'log']);
        \Carbon\Carbon::setLocale('pt_BR');

        Gate::policy(VeiculoAbastecimento::class, VeiculoAbastecimentoPolicy::class);
        Gate::policy(VeiculoDiarioBordo::class, VeiculoDiarioBordoPolicy::class);
        Gate::policy(VeiculoChecklistServico::class, VeiculoChecklistServicoPolicy::class);

        Route::macro('moduleAbility', function (string $ability): Route {
            if (! in_array($ability, ModuleAccess::ABILITIES, true)) {
                throw new InvalidArgumentException("Habilidade de módulo inválida: {$ability}");
            }

            $action = $this->getAction();
            $action[ModuleAccess::ROUTE_ABILITY_KEY] = $ability;

            return $this->setAction($action);
        });

        // Mantém estoque_saldos consistente com estoque_movimentacoes.
        \App\Models\Estoque\Movimentacao::observe(\App\Observers\EstoqueMovimentacaoObserver::class);
    }
}
