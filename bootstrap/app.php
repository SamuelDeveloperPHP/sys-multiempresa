<?php

use App\Http\Middleware\EnsureCompanySelected;
use App\Http\Middleware\EnsureObraSelected;
use App\Http\Middleware\EnsureJarvisAccess;
use App\Http\Middleware\ModuleAccess;
use App\Http\Middleware\RequestActivityLogger;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// middlewares de rota
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Illuminate\Support\Facades\Route::middleware(['web', \App\Http\Middleware\HandleInertiaRequests::class])
                ->prefix('portal')
                ->name('portal.')
                ->group(base_path('routes/portal.php'));

            // Fora do grupo web: o monitor externo não precisa de sessão nem de login.
            Illuminate\Support\Facades\Route::get('/saude/{token}', \App\Http\Controllers\MonitorSaudeController::class)
                ->middleware('throttle:30,1')
                ->name('saude.monitor');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {

        // 🔹 define o grupo WEB completo
        $middleware->web(append: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            VerifyCsrfToken::class,
            SubstituteBindings::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            RequestActivityLogger::class,
            // Exige TOTP para contas privilegiadas e para qualquer conta que o ativou.
            \App\Http\Middleware\EnsureTwoFactorAuthenticated::class,
            // Redireciona motoristas que tentam acessar URLs desktop para /mobile/veiculos
            \App\Http\Middleware\RedirectMotoristaToMobile::class,
            // Headers de segurança (clickjacking, MIME sniffing, HSTS)
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        // 🔹 aliases de middlewares de rota
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureCompanySelected::class);
        $middleware->prependToPriorityList(EnsureCompanySelected::class, \App\Http\Middleware\EnsureTwoFactorAuthenticated::class);
        $middleware->alias([
            'auth'          => Authenticate::class,
            'verified'      => EnsureEmailIsVerified::class,
            'company'       => EnsureCompanySelected::class,
            'obra'          => EnsureObraSelected::class,
            'jarvis.access' => EnsureJarvisAccess::class,
            'module.access' => ModuleAccess::class,
            'lastseen'      => UpdateLastSeen::class,
            'activity'      => RequestActivityLogger::class,
            'mobile.access' => \App\Http\Middleware\EnsureCanAccessMobile::class,
        ]);

        // redirects padrão
        $middleware->redirectTo(
            guests: '/login',
            users: '/dashboard',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Continua no arquivo de log; aqui ganha agrupamento e tela (config/erros.php).
        $exceptions->report(function (Throwable $e): void {
            app(\App\Services\Erros\RegistroErros::class)->excecao($e);
        });
        $exceptions->dontFlash(['user_password', 'user_password_confirmation', 'two_factor_secret', 'recovery_codes', 'image']);
        // 419 (CSRF/sessão expirada): em vez de erro cru, volta para a página
        // anterior com um aviso. O redirect renova o cookie XSRF-TOKEN, então
        // a nova tentativa passa. Padrão recomendado do Inertia.
        $exceptions->respond(new \App\Support\RenderApplicationError);
    })->create();
