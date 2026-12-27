<?php

use App\Http\Controllers\Admin\AuditLogController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ObraSelectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\ModuleController;
use App\Http\Controllers\Admin\ObraController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\Post\PostImageController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\TagController as AdminTagController;

/*
|--------------------------------------------------------------------------
| Página inicial
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (request()->header('X-Inertia')) {
        return \Inertia\Inertia::location(route('fleet.home'));
    }

    return view('fleet-landing');
})->name('fleet.home');

Route::get('/demonstracao-frota', function () {
    return \Inertia\Inertia::render('Portal/Welcome', ['compact' => request()->boolean('compact')])
        ->toResponse(request())
        ->header('X-Robots-Tag', 'noindex');
})->name('fleet.demo');

Route::get('/sitemap.xml', function () {
    return response()->view('fleet-sitemap', [], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('fleet.sitemap');

Route::get('/robots.txt', function () {
    return response("User-agent: *\nAllow: /\n\nSitemap: ".route('fleet.sitemap')."\n", 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
    ]);
});

/*
| Verificação PÚBLICA da Ficha de EPI (NR-6) — acessível por QR, sem login.
| O código é aleatório (32 hex) = link não-listado. Permite ao Auditor-Fiscal
| do Trabalho conferir a autenticidade/integridade do documento impresso.
*/
Route::get('/ficha-epi/verificar/{codigo}', [\App\Http\Controllers\Admin\FuncionarioController::class, 'verificarFichaEpi'])
    ->name('ficha-epi.verificar');

/*
|--------------------------------------------------------------------------
| Service Worker (PWA) — servido na raiz para ter escopo global "/"
|--------------------------------------------------------------------------
| Em PROD: serve o sw.js gerado pelo Vite (com reescrita de paths).
| Em DEV:  serve um "kill-switch SW" que se auto-desregistra, limpa caches
|          e força reload — necessário porque um SW antigo cacheado pode
|          continuar interceptando o HTML cacheado (com [::1]:5173) e
|          impedindo que a versão nova chegue ao browser.
*/
Route::get('/sw.js', function () {
    // -----------------------------------------------------------------------
    // DEV: Kill-Switch SW (auto-destrutivo)
    // -----------------------------------------------------------------------
    // O browser CHECA atualização do /sw.js a cada navegação. Quando ele
    // pegar esse kill-switch, vai:
    //   1) install: skipWaiting() → ativa imediatamente
    //   2) activate: limpa CacheStorage + desregistra a si mesmo +
    //                navega cada client para client.url (reload fresh)
    //   3) fetch: NÃO intercepta — deixa tudo passar direto pro servidor
    // Resultado: na próxima navegação o HTML vem fresh do Laravel, sem SW.
    if (!app()->environment('production')) {
        $kill = <<<'JS'
// === Kill-Switch Service Worker (DEV ONLY) ===
// Auto-desregistra, limpa caches e recarrega clients controlados.
// Servido pela rota Laravel /sw.js quando APP_ENV != production.

self.addEventListener('install', (event) => {
    // Pula o estado "waiting" — ativa assim que instala
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        try {
            // 1) Toma controle imediato dos clients
            await self.clients.claim();

            // 2) Limpa TODOS os caches do CacheStorage (workbox, runtime, etc)
            const cacheNames = await caches.keys();
            await Promise.all(cacheNames.map(n => caches.delete(n)));

            // 3) Desregistra a si mesmo
            await self.registration.unregister();

            // 4) Força reload de todos os clients (HTML virá fresh do server)
            const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            for (const client of clients) {
                try {
                    // navigate() força reload sem manter histórico bagunçado
                    await client.navigate(client.url);
                } catch (e) {
                    // Fallback: postMessage (caso navigate falhe)
                    try { client.postMessage({ type: 'SW_KILLED_RELOAD' }); } catch (_) {}
                }
            }
        } catch (e) {
            // Silencia — não há nada para fazer em caso de erro aqui
        }
    })());
});

// NÃO interceptamos fetch — todas as requisições vão direto pro servidor.
// Sem listener de fetch, o SW não controla nenhuma resposta.
JS;
        return response($kill, 200, [
            'Content-Type' => 'application/javascript',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    // -----------------------------------------------------------------------
    // PROD: sw.js do Vite com reescrita de paths
    // -----------------------------------------------------------------------
    $file = public_path('build/sw.js');
    if (!file_exists($file)) {
        return response('// service worker ainda não foi gerado (rode `npm run build`)', 200, [
            'Content-Type' => 'application/javascript',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    // O sw.js gerado pelo Vite usa paths RELATIVOS (./workbox-XXX, assets/Y.js).
    // Como servimos a partir da raiz "/sw.js", esses paths resolvem para a
    // raiz pública (404). Reescrevemos cada um para apontar para /build/.
    $content = file_get_contents($file);
    $content = preg_replace_callback(
        '#(["\'])(?:\./)?(workbox-[a-f0-9]+(?:\.js)?)\1#',
        fn($m) => $m[1] . '/build/' . $m[2] . $m[1],
        $content
    );
    $content = preg_replace(
        '#(["\'])assets/#',
        '$1/build/assets/',
        $content
    );
    $content = preg_replace(
        '#(["\'])manifest\.webmanifest\1#',
        '$1/manifest.webmanifest$1',
        $content
    );
    // Não há mais NavigationRoute no sw.js gerado (navigateFallback: null no
    // vite.config.js). Ela servia /offline.html em TODA navegação, direto do
    // precache e sem tocar a rede — o que travava acesso direto/F5 em /mobile/*
    // num loop de reload. As navegações agora caem no runtimeCaching
    // (mobile-pages-v3, auth-shell), que tenta a rede primeiro.
    // As reescritas acima bastam: /offline.html já é absoluto no manifest.

    return response($content, 200, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->name('sw.js');

/*
|--------------------------------------------------------------------------
| Dev-only: página de limpeza manual de SW + caches
|--------------------------------------------------------------------------
| Backup caso o kill-switch /sw.js não pegue (ex: usuário em offline ou
| browser que não está checando update). Acesse http://127.0.0.1:8000/_dev/reset-sw
| que executa unregister + caches.delete + reload com feedback visual.
*/
Route::get('/_dev/reset-sw', function () {
    abort_if(app()->environment('production'), 404);
    return response(<<<'HTML'
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Reset SW — Ambiente de desenvolvimento</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  body { font-family: system-ui, sans-serif; max-width: 640px; margin: 40px auto; padding: 0 20px; color: #1f2937; background: #f9fafb; }
  h1 { color: #557bbb; }
  pre { background: #111827; color: #e5e7eb; padding: 16px; border-radius: 8px; font-size: 13px; overflow-x: auto; }
  .ok { color: #10b981; font-weight: bold; }
  .err { color: #ef4444; }
  button { background: #557bbb; color: white; border: 0; padding: 10px 16px; border-radius: 6px; font-size: 14px; cursor: pointer; margin-right: 8px; }
  button:hover { background: #4263a3; }
</style>
</head>
<body>
<h1>Reset Service Worker (DEV)</h1>
<p>Limpa Service Workers, CacheStorage e força nova navegação fresh do servidor.</p>
<pre id="log">[aguardando…]</pre>
<button onclick="goHome()">Ir para /</button>
<button onclick="goMobile()">Ir para /mobile/veiculos</button>
<script>
const log = document.getElementById('log');
function put(msg, cls) {
  const line = document.createElement('div');
  if (cls) line.className = cls;
  line.textContent = msg;
  log.appendChild(line);
}
log.textContent = '';

(async () => {
  try {
    if ('serviceWorker' in navigator) {
      const regs = await navigator.serviceWorker.getRegistrations();
      put('SWs encontrados: ' + regs.length);
      for (const r of regs) {
        const ok = await r.unregister();
        put(' • unregister ' + r.scope + ' → ' + (ok ? 'OK' : 'FAIL'), ok ? 'ok' : 'err');
      }
    } else {
      put('serviceWorker API indisponível neste browser', 'err');
    }
    if (window.caches) {
      const keys = await caches.keys();
      put('Caches encontrados: ' + keys.length);
      for (const k of keys) {
        const ok = await caches.delete(k);
        put(' • delete cache ' + k + ' → ' + (ok ? 'OK' : 'FAIL'), ok ? 'ok' : 'err');
      }
    }
    put('');
    put('✓ LIMPEZA CONCLUÍDA. Feche esta aba e abra uma NOVA aba em http://127.0.0.1:8000', 'ok');
    put('  (não recarregue esta aba — abra uma nova para garantir contexto fresh)');
  } catch (e) {
    put('ERRO: ' + e.message, 'err');
  }
})();

function goHome() { window.location.href = '/'; }
function goMobile() { window.location.href = '/mobile/veiculos'; }
</script>
</body>
</html>
HTML, 200, ['Content-Type' => 'text/html; charset=utf-8']);
})->name('dev.reset-sw');

/*
|--------------------------------------------------------------------------
| Health-check público (sem auth)
|--------------------------------------------------------------------------
| Endpoint super leve usado pelo client (useOnlineStatus) para detectar
| conexão real com o servidor. Diferente de navigator.onLine, que só
| responde a "modo avião", esse ping detecta também:
|   - WiFi conectado mas sem internet
|   - WiFi caindo / instabilidade
|   - Captive portals
|   - DNS quebrado
| Retorna 204 No Content (sem corpo, sem cookies) para minimizar tráfego.
*/
Route::get('/health/ping', function () {
    return response()->noContent()->header('Cache-Control', 'no-store');
})->name('health.ping');

// Erros do navegador. Fora de /admin e /mobile porque atende os dois.
Route::post('/registro-erros', \App\Http\Controllers\RegistrarErroController::class)
    ->middleware(['auth', 'throttle:30,1'])->name('erros.registrar');

Route::get('/manifest.webmanifest', function () {
    $file = public_path('build/manifest.webmanifest');
    if (!file_exists($file)) {
        // Fallback inline se o build ainda não rodou
        return response()->json([
            'name' => config('app.name'),
            'short_name' => config('app.name'),
            'theme_color' => '#557bbb',
            'background_color' => '#ffffff',
            'display' => 'standalone',
            'start_url' => '/mobile/veiculos',
            'icons' => [
                ['src' => '/imagens/icons/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
            ],
        ])->header('Content-Type', 'application/manifest+json');
    }
    return response(file_get_contents($file), 200, [
        'Content-Type' => 'application/manifest+json',
    ]);
})->name('manifest');

/*
|--------------------------------------------------------------------------
| Rotas de autenticação (Breeze)
|--------------------------------------------------------------------------
*/
require __DIR__ . '/auth.php';


/*
|--------------------------------------------------------------------------
| Rotas publicas do Blog (Breeze)
|--------------------------------------------------------------------------
*/
require __DIR__ . '/blog.php';
require __DIR__ . '/jarvis-api.php';
require __DIR__ . '/mobile.php';

/*
|--------------------------------------------------------------------------
| Página pública do funcionário (QR Code do crachá) — DESATIVADA
|--------------------------------------------------------------------------
| Desativada porque o id é sequencial e a página não pede login: trocando o
| número, qualquer pessoa via nome, foto, matrícula, admissão, função, setor,
| filial e empresa de funcionários de todas as empresas (LGPD).
| Antes de reativar, trocar o {id} por um código não sequencial (como a ficha
| de EPI). O QR Code dos crachás continua apontando para cá e hoje dá 404.
*/
// Route::get('/detalhes/funcionario/{id}', [\App\Http\Controllers\PublicFuncionarioController::class, 'show'])
//     ->whereNumber('id')
//     ->name('public.funcionario.show');


/*
|--------------------------------------------------------------------------
| Perfil do usuário (apenas logado)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::get('/profile',  [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
    // Security and Extended Profile Routes
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::post('/profile/location', [ProfileController::class, 'updateLocation'])->name('profile.location.update');
    
    // 2FA Routes (if we use ProfileController directly)
    Route::post('/profile/2fa/generate', [ProfileController::class, 'generate2faSecret'])->name('profile.2fa.generate');
    Route::post('/profile/2fa/enable', [ProfileController::class, 'enable2fa'])->name('profile.2fa.enable');
    Route::post('/profile/2fa/disable', [ProfileController::class, 'disable2fa'])->name('profile.2fa.disable');
});

/*
|--------------------------------------------------------------------------
| Fluxo de empresas ANTES de escolher empresa
| (sem middleware "company")
|--------------------------------------------------------------------------
|
| Aqui o usuário está logado, mas ainda pode não ter empresa ativa.
| Use nomes de rota diferentes de "companies.index" para não conflitar
| com as rotas administrativas.
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    // Tela para escolher a empresa atual
    Route::get('/companies/select', [CompanyController::class, 'select'])
        ->name('companies.select');

    // Define a empresa atual na sessão
    Route::post('/companies/set', [CompanyController::class, 'set'])
        ->name('companies.set');

    // Se quiser permitir criar empresa fora do admin
    Route::get('/companies/create', [CompanyController::class, 'create'])
        ->middleware(['company', 'module.access'])->moduleAbility('create')->name('companies.setup.create');

    Route::post('/companies', [CompanyController::class, 'store'])
        ->middleware(['company', 'module.access'])->moduleAbility('create')->name('companies.setup.store');

    // Lista simples de empresas para o assistente de seleção
    // (nome diferente para não bater com "companies.index" do admin)
    Route::get('/companies', [CompanyController::class, 'index'])
        ->name('companies.list');

    /*
    |------------------------------------------------------------------
    | Seleção de Obra (antes de entrar no contexto de obra)
    |------------------------------------------------------------------
    */
    Route::get('/obras/select',  [ObraSelectionController::class, 'select'])->name('obras.select');
    Route::post('/obras/set',    [ObraSelectionController::class, 'set'])->name('obras.set');
    Route::post('/obras/switch', [ObraSelectionController::class, 'switch'])->name('obras.switch');
});

/*
|--------------------------------------------------------------------------
| Rotas que exigem usuário logado + empresa selecionada
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'company', 'lastseen'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Dashboard principal
    |--------------------------------------------------------------------------
    */

    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('module.access')->name('dashboard');
    Route::view('/jarvis', 'jarvis')
        ->middleware('jarvis.access')
        ->name('jarvis.index');

    // Avisos do sino do painel (defeitos 3D novos da empresa/filial ativa).
    // Fora do module.access: a tela consulta de tempos em tempos e o module.access
    // grava um log a cada acesso. A permissão do módulo é conferida no serviço.
    Route::get('/avisos', [\App\Http\Controllers\AvisosController::class, 'index'])->name('avisos.index');

    /*
    |--------------------------------------------------------------------------
    | Área administrativa /admin protegida por module.access
    |--------------------------------------------------------------------------
    |
    | Prefixo de URL: /admin/...
    | Nomes de rota batendo com a tabela "modules".
    |--------------------------------------------------------------------------
    */

    Route::prefix('admin')
        ->middleware('module.access')
        ->group(function () {

            // Biometria do próprio usuário (gestão de credenciais WebAuthn)
            // FASE 7.C — múltiplas credenciais para validar saída do estoque
            Route::get('perfil/biometria',
                [\App\Http\Controllers\Admin\BiometriaController::class, 'index'])
                ->name('admin.perfil.biometria.index');
            Route::delete('perfil/biometria/{credentialId}',
                [\App\Http\Controllers\Admin\BiometriaController::class, 'destroy'])
                ->name('admin.perfil.biometria.destroy');

            /*
            |------------------------------------------------------------------
            | Usuários - listagens especiais (ativos / inativos) + permissões
            |------------------------------------------------------------------
            |
            | Na tabela modules você tinha:
            |  users.index, users.active, users.inactive,
            |  admin.users.permissions.index
            |------------------------------------------------------------------
            */

            // /admin/users/active -> users.active
            Route::get('users/active', [AdminUserController::class, 'active'])
                ->name('users.active');

            // /admin/users/inactive -> users.inactive
            Route::get('users/inactive', [AdminUserController::class, 'inactive'])
                ->name('users.inactive');

            // /admin/users/permissions -> admin.users.permissions.index
            Route::get('users/permissions', [AdminUserController::class, 'permissionsIndex'])
                ->name('admin.users.permissions.index');

            /*
            |------------------------------------------------------------------
            | Backups
            |------------------------------------------------------------------
            | /admin/backups -> admin.backups.index
            */

            Route::get('backups', function () {
                return 'Página de backups (ajustar controller depois)';
            })->name('admin.backups.index');

            Route::get('configuracao/auditoria', [AuditLogController::class, 'index'])
                ->name('admin.audit.index');

            // Dados do servidor inteiro: além da permissão, só o Administrador Master entra.
            Route::get('configuracao/saude', [\App\Http\Controllers\Admin\SaudeController::class, 'index'])
                ->name('admin.saude.index');
            Route::get('configuracao/erros', [\App\Http\Controllers\Admin\ErroController::class, 'index'])
                ->name('admin.erros.index');
            Route::get('configuracao/erros/{erro}', [\App\Http\Controllers\Admin\ErroController::class, 'show'])
                ->whereNumber('erro')->name('admin.erros.show');
            Route::put('configuracao/erros/{erro}', [\App\Http\Controllers\Admin\ErroController::class, 'situacao'])
                ->whereNumber('erro')->moduleAbility('edit')->name('admin.erros.situacao');


            /*
            |------------------------------------------------------------------
            | Empresas (admin)
            |------------------------------------------------------------------
            | Resource em /admin/companies -> companies.*
            | (companies.index casa com módulo "Empresas")
            */

            Route::get('companies/{company}/logo', [CompanyController::class, 'logo'])->moduleAbility('view')->name('companies.logo');
            Route::resource('companies', CompanyController::class);

            /*
            |------------------------------------------------------------------
            | Obras (admin)
            |------------------------------------------------------------------
            | URLs:      /admin/obras/...
            | RouteName: admin.obras.*
            |------------------------------------------------------------------
            */

            Route::get('obras',                              [ObraController::class, 'index'])->name('admin.obras.index');
            Route::get('obras/create',                       [ObraController::class, 'create'])->name('admin.obras.create');
            Route::post('obras',                             [ObraController::class, 'store'])->name('admin.obras.store');
            Route::get('obras/{obra}',                       [ObraController::class, 'show'])->name('admin.obras.show');
            Route::get('obras/{obra}/edit',                  [ObraController::class, 'edit'])->name('admin.obras.edit');
            Route::put('obras/{obra}',                       [ObraController::class, 'update'])->name('admin.obras.update');
            Route::delete('obras/{obra}',                    [ObraController::class, 'destroy'])->name('admin.obras.destroy');
            // Gestão de usuários por obra
            Route::get('obras/{obra}/usuarios',              [ObraController::class, 'users'])->name('admin.obras.users');
            Route::post('obras/{obra}/usuarios',             [ObraController::class, 'attachUser'])->name('admin.obras.users.attach');
            Route::delete('obras/{obra}/usuarios/{user}',    [ObraController::class, 'detachUser'])->name('admin.obras.users.detach');


            /*
            |------------------------------------------------------------------
            | Módulos
            |------------------------------------------------------------------
            | URLs:      /admin/configuracao/modulo/...
            | RouteName: admin.modules.*
            | (é isso que está na tabela modules)
            |------------------------------------------------------------------
            */

            Route::get('configuracao/modulo',                    [ModuleController::class, 'index'])->name('admin.modules.index');
            Route::get('configuracao/modulo/create',             [ModuleController::class, 'create'])->name('admin.modules.create');
            Route::get('configuracao/modulo/show/{module}',      [ModuleController::class, 'show'])->name('admin.modules.show');
            Route::get('configuracao/modulo/edit/{module}',      [ModuleController::class, 'edit'])->name('admin.modules.edit');
            Route::post('configuracao/modulo/store',             [ModuleController::class, 'store'])->name('admin.modules.store');
            Route::put('configuracao/modulo/update/{module}',    [ModuleController::class, 'update'])->name('admin.modules.update');
            Route::delete('configuracao/modulo/destroy/{module}', [ModuleController::class, 'destroy'])->name('admin.modules.destroy');


            /*
            |------------------------------------------------------------------
            | Usuários (admin) - CRUD principal
            |------------------------------------------------------------------
            | URLs:      /admin/configuracao/users/...
            | RouteName: users.*   (pra casar com modules: "users.index")
            | Se você preferir realmente "admin.users.*", é só atualizar
            | a coluna route_name da tabela modules pra bater com isso.
            |------------------------------------------------------------------
            */

            Route::get('configuracao/users',                 [AdminUserController::class, 'index'])->name('admin.users.index');
            Route::get('configuracao/users/create',          [AdminUserController::class, 'create'])->name('admin.users.create');
            Route::get('configuracao/users/show/{user}',     [AdminUserController::class, 'show'])->name('admin.users.show');
            Route::get('configuracao/users/edit/{user}',     [AdminUserController::class, 'edit'])->name('admin.users.edit');

            Route::post('configuracao/users/store',          [AdminUserController::class, 'store'])->name('admin.users.store');
            Route::put('configuracao/users/update/{user}',   [AdminUserController::class, 'update'])->name('admin.users.update');
            Route::delete('configuracao/users/destroy/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');

            // Ativar / bloquear usuário
            Route::post('configuracao/users/{user}/toggle-status', [AdminUserController::class, 'toggleStatus'])
                ->name('users.toggle-status');
            Route::post('configuracao/users/{user}/reset-two-factor', [AdminUserController::class, 'resetTwoFactor'])
                ->moduleAbility('edit')->name('admin.users.two-factor.reset');

            /*
            |------------------------------------------------------------------
            | Funcionários (admin) - Cadastros > Departamento Pessoal
            |------------------------------------------------------------------
            */
            Route::get('cadastros/funcionarios',                 [\App\Http\Controllers\Admin\FuncionarioController::class, 'index'])->name('admin.funcionarios.index');
            Route::get('cadastros/funcionarios/create',          [\App\Http\Controllers\Admin\FuncionarioController::class, 'create'])->name('admin.funcionarios.create');
            Route::post('cadastros/funcionarios/store',          [\App\Http\Controllers\Admin\FuncionarioController::class, 'store'])->name('admin.funcionarios.store');
            // Importação de cadastro por documento (Ficha de Registro) — pré-preenche o form (sem IA)
            Route::post('cadastros/funcionarios/extrair-documento', [\App\Http\Controllers\Admin\FuncionarioController::class, 'extrairDocumento'])->name('admin.funcionarios.extrair-documento');
            // OCR client-side (PDF.js + Tesseract.js): recebe o texto e só faz o parse
            Route::post('cadastros/funcionarios/extrair-texto', [\App\Http\Controllers\Admin\FuncionarioController::class, 'extrairTexto'])->name('admin.funcionarios.extrair-texto');
            Route::get('cadastros/funcionarios/show/{funcionario}', [\App\Http\Controllers\Admin\FuncionarioController::class, 'show'])->name('admin.funcionarios.show');
            // Emissão (preview + assinatura) e geração (snapshot) da ficha de EPI
            Route::get('cadastros/funcionarios/{funcionario}/ficha-epi', [\App\Http\Controllers\Admin\FuncionarioController::class, 'fichaEpi'])->name('admin.funcionarios.ficha-epi');
            Route::post('cadastros/funcionarios/{funcionario}/ficha-epi', [\App\Http\Controllers\Admin\FuncionarioController::class, 'gerarFichaEpi'])->name('admin.funcionarios.ficha-epi.gerar');
            Route::get('cadastros/funcionarios/edit/{funcionario}', [\App\Http\Controllers\Admin\FuncionarioController::class, 'edit'])->name('admin.funcionarios.edit');
            Route::put('cadastros/funcionarios/update/{funcionario}', [\App\Http\Controllers\Admin\FuncionarioController::class, 'update'])->name('admin.funcionarios.update');
            Route::delete('cadastros/funcionarios/destroy/{funcionario}', [\App\Http\Controllers\Admin\FuncionarioController::class, 'destroy'])->name('admin.funcionarios.destroy');

            // Senha de retirada de estoque do funcionário (Fase 1 do fluxo de retirada)
            Route::put('funcionarios/{funcionario}/senha-retirada',
                [\App\Http\Controllers\Admin\FuncionarioSenhaRetiradaController::class, 'update'])
                ->name('admin.funcionarios.senha-retirada.update');
            Route::delete('funcionarios/{funcionario}/senha-retirada',
                [\App\Http\Controllers\Admin\FuncionarioSenhaRetiradaController::class, 'destroy'])
                ->name('admin.funcionarios.senha-retirada.destroy');

            // Funcionários Anexos (Arquivos)
            Route::post('funcionarios/anexos', [\App\Http\Controllers\Admin\FuncionarioController::class, 'adicionarAnexos'])->name('admin.funcionarios.adicionar_anexos');
            Route::post('funcionarios/{funcionario}/foto', [\App\Http\Controllers\Admin\FuncionarioController::class, 'salvarFotoPerfil'])->name('admin.funcionarios.salvar_foto');
            Route::get('funcionarios/{funcionario}/foto', [\App\Http\Controllers\Admin\FuncionarioController::class, 'foto'])->name('admin.funcionarios.foto');
            Route::get('funcionarios/documentos/{anexo}/arquivo', [\App\Http\Controllers\Admin\FuncionarioController::class, 'visualizarDocumento'])->name('admin.funcionarios.documentos.arquivo');
            Route::get('funcionarios/{funcionario}/anexos', [\App\Http\Controllers\Admin\FuncionarioController::class, 'anexos'])->name('admin.funcionarios.anexos');
            Route::post('funcionarios/documentos/aprovar', [\App\Http\Controllers\Admin\FuncionarioController::class, 'aprovarDocumentos'])->name('admin.funcionarios.aprovar_documentos');
            Route::delete('funcionarios/documentos/{id}', [\App\Http\Controllers\Admin\FuncionarioController::class, 'excluirDocumento'])->name('admin.funcionarios.excluir_documento');

            // (removido) Route::resource('funcionarios', ...) — gerava nomes duplicados
            // com as rotas individuais "cadastros/funcionarios/*" acima. CRUD ja coberto.

            // Fornecedores (cadastro compartilhado entre módulos)
            // O nome do parâmetro precisa bater com o do controller ($fornecedor), senão o Laravel entrega um registro vazio.
            Route::resource('fornecedores', \App\Http\Controllers\Admin\FornecedorController::class, ['as' => 'admin'])
                ->only(['index', 'store', 'update', 'destroy'])
                ->parameters(['fornecedores' => 'fornecedor']);

            /*
            |------------------------------------------------------------------
            | Frota (admin)
            |------------------------------------------------------------------
            | URLs base:  /admin/frota/...
            | RouteNames: admin.frota.*
            |
            | Controllers consolidados em App\Http\Controllers\Admin\Frota.
            | Substitui o antigo Admin\VeiculoController (que foi removido).
            |------------------------------------------------------------------
            */
            Route::prefix('frota')->name('admin.frota.')->group(function () {
                // Veiculos — endpoints extra antes do resource (subcategorias AJAX, galeria de imagens)
                Route::get('veiculos/subcategorias/{categoria}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'pesquisarSubcategoria'])
                    ->name('veiculos.subcategorias');
                Route::post('veiculos/{veiculo}/imagens', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeImage'])
                    ->moduleAbility('create')
                    ->name('veiculos.imagens.store');
                Route::delete('veiculos/imagens/{imagem}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'deleteImage'])
                    ->moduleAbility('delete')
                    ->name('veiculos.imagens.destroy');
                // Arquivos privados servidos após autenticação e escopo de empresa.
                Route::get('veiculos/{veiculo}/imagens/{imagem}/arquivo', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'viewImagem'])
                    ->name('veiculos.imagens.view');
                Route::get('veiculos/{veiculo}/imagem-principal', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'viewImagemPrincipal'])
                    ->name('veiculos.imagem-principal');
                // OS preventiva: cadastro a partir do Dashboard de Ciclos
                Route::post('veiculos/{veiculo}/os-preventiva', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeOsPreventiva'])
                    ->moduleAbility('create')
                    ->name('veiculos.os-preventiva.store');
                // Checklist de itens do ciclo (+ pendências herdadas) para o modal de OS
                Route::get('veiculos/{veiculo}/os-preventiva/itens', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'osPreventivaItens'])
                    ->name('veiculos.os-preventiva.itens');
                // Backlog de pendências (manutenção diferida) do veículo
                Route::get('veiculos/{veiculo}/pendencias-preventiva/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'pendenciasPreventiva'])
                    ->name('veiculos.pendencias-preventiva.list');
                // OS preventiva: ver / editar / status / excluir (bind {osPreventiva})
                Route::get('os-preventiva/{osPreventiva}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'showOsPreventiva'])
                    ->name('os-preventiva.show');
                Route::put('os-preventiva/{osPreventiva}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateOsPreventiva'])
                    ->moduleAbility('edit')
                    ->name('os-preventiva.update');
                Route::patch('os-preventiva/{osPreventiva}/status', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateStatusOsPreventiva'])
                    ->moduleAbility('edit')
                    ->name('os-preventiva.status');
                Route::delete('os-preventiva/{osPreventiva}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyOsPreventiva'])
                    ->moduleAbility('delete')
                    ->name('os-preventiva.destroy');
                // Stream do PDF de uma nota fiscal específica da OS preventiva (inline)
                Route::get('os-preventiva/{osPreventiva}/notas/{idx}/arquivo', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'viewNotaArquivoPreventiva'])
                    ->where('idx', '[0-9]+')->name('os-preventiva.nota-arquivo');

                // CRUDs aninhados das abas Show
                Route::get('veiculos/{veiculo}/manutencoes/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listManutencoes'])
                    ->name('veiculos.manutencoes.list');
                Route::post('veiculos/{veiculo}/manutencoes', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeManutencao'])
                    ->moduleAbility('create')
                    ->name('veiculos.manutencoes.store');
                Route::put('manutencoes/{manutencao}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateManutencao'])
                    ->moduleAbility('edit')
                    ->name('manutencoes.update');
                Route::delete('manutencoes/{manutencao}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyManutencao'])
                    ->moduleAbility('delete')
                    ->name('manutencoes.destroy');
                Route::get('manutencoes/{manutencao}/notas/{idx}/arquivo', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'viewNotaArquivo'])
                    ->whereNumber('idx')->name('manutencoes.nota-arquivo');

                // Listagens paginadas (GET JSON, busca as-you-type) das abas do veículo
                Route::get('veiculos/{veiculo}/seguros/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listSeguros'])
                    ->name('veiculos.seguros.list');
                Route::get('veiculos/{veiculo}/ipvas/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listIpvas'])
                    ->name('veiculos.ipvas.list');
                Route::get('veiculos/{veiculo}/depreciacoes/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listDepreciacoes'])
                    ->name('veiculos.depreciacoes.list');
                Route::get('veiculos/{veiculo}/depreciacao/estimativa', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'estimativaDepreciacao'])
                    ->name('veiculos.depreciacao.estimativa');
                Route::put('veiculos/{veiculo}/depreciacao/parametros', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'salvarParametrosDepreciacao'])
                    ->moduleAbility('edit')
                    ->name('veiculos.depreciacao.parametros');
                Route::post('veiculos/{veiculo}/depreciacao/recalcular', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'recalcularDepreciacao'])
                    ->moduleAbility('edit')
                    ->name('veiculos.depreciacao.recalcular');
                Route::get('veiculos/{veiculo}/tacografos/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listTacografos'])
                    ->name('veiculos.tacografos.list');
                Route::get('veiculos/{veiculo}/abastecimentos/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listAbastecimentos'])
                    ->name('veiculos.abastecimentos.list');
                Route::get('veiculos/{veiculo}/medicoes/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listMedicoes'])
                    ->name('veiculos.medicoes.list');
                // Abastecimentos: CRUD a partir da aba (modal), redireciona back().
                // Aninhado sob veiculos p/ não colidir com o resource legado.
                Route::post('veiculos/{veiculo}/abastecimentos', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeAbastecimento'])
                    ->moduleAbility('create')
                    ->name('veiculos.abastecimentos.store');
                Route::put('veiculos/{veiculo}/abastecimentos/{abastecimento}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateAbastecimento'])
                    ->moduleAbility('edit')
                    ->name('veiculos.abastecimentos.update');
                Route::delete('veiculos/{veiculo}/abastecimentos/{abastecimento}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyAbastecimento'])
                    ->moduleAbility('delete')
                    ->name('veiculos.abastecimentos.destroy');
                // Medições (hodômetro/horímetro): CRUD via id cru (2 tabelas por tipo_hr)
                Route::post('veiculos/{veiculo}/medicoes', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeMedicao'])
                    ->moduleAbility('create')
                    ->name('veiculos.medicoes.store');
                Route::put('veiculos/{veiculo}/medicoes/{id}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateMedicao'])
                    ->whereNumber('id')->moduleAbility('edit')->name('veiculos.medicoes.update');
                Route::delete('veiculos/{veiculo}/medicoes/{id}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyMedicao'])
                    ->whereNumber('id')->moduleAbility('delete')->name('veiculos.medicoes.destroy');
                Route::get('veiculos/{veiculo}/servicos-preventiva/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listServicosPreventiva'])
                    ->name('veiculos.servicos-preventiva.list');

                // FIPE — cascata Marca/Modelo/Ano/Valor do formulário de veículo
                Route::get('fipe/tabela-referencia', [\App\Http\Controllers\Admin\Frota\FipeController::class, 'tabelaReferencia'])->name('fipe.tabela-referencia');
                Route::get('fipe/marcas', [\App\Http\Controllers\Admin\Frota\FipeController::class, 'marcas'])->name('fipe.marcas');
                Route::get('fipe/modelos', [\App\Http\Controllers\Admin\Frota\FipeController::class, 'modelos'])->name('fipe.modelos');
                Route::get('fipe/anos', [\App\Http\Controllers\Admin\Frota\FipeController::class, 'anos'])->name('fipe.anos');
                Route::get('fipe/valor', [\App\Http\Controllers\Admin\Frota\FipeController::class, 'valor'])->name('fipe.valor');

                // Combustíveis + fatores de emissão (tela de referência do admin)
                Route::get('combustiveis', [\App\Http\Controllers\Admin\Frota\CombustivelController::class, 'index'])->name('combustiveis.index');
                Route::post('combustiveis', [\App\Http\Controllers\Admin\Frota\CombustivelController::class, 'store'])->name('combustiveis.store');
                Route::put('combustiveis/{combustivel}', [\App\Http\Controllers\Admin\Frota\CombustivelController::class, 'update'])->name('combustiveis.update');
                Route::delete('combustiveis/{combustivel}', [\App\Http\Controllers\Admin\Frota\CombustivelController::class, 'destroy'])->name('combustiveis.destroy');

                Route::post('veiculos/{veiculo}/ipvas', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeIpva'])
                    ->moduleAbility('create')
                    ->name('veiculos.ipvas.store');
                Route::put('ipvas/{ipva}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateIpva'])
                    ->moduleAbility('edit')
                    ->name('ipvas.update');
                Route::delete('ipvas/{ipva}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyIpva'])
                    ->moduleAbility('delete')
                    ->name('ipvas.destroy');

                Route::post('veiculos/{veiculo}/seguros', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeSeguro'])
                    ->moduleAbility('create')
                    ->name('veiculos.seguros.store');
                Route::put('seguros/{seguro}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateSeguro'])
                    ->moduleAbility('edit')
                    ->name('seguros.update');
                Route::delete('seguros/{seguro}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroySeguro'])
                    ->moduleAbility('delete')
                    ->name('seguros.destroy');

                Route::post('veiculos/{veiculo}/depreciacoes', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeDepreciacao'])
                    ->moduleAbility('create')
                    ->name('veiculos.depreciacoes.store');
                Route::put('depreciacoes/{depreciacao}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateDepreciacao'])
                    ->moduleAbility('edit')
                    ->name('depreciacoes.update');
                Route::delete('depreciacoes/{depreciacao}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyDepreciacao'])
                    ->moduleAbility('delete')
                    ->name('depreciacoes.destroy');

                Route::post('veiculos/{veiculo}/tacografos', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeTacografo'])
                    ->moduleAbility('create')
                    ->name('veiculos.tacografos.store');
                Route::put('tacografos/{tacografo}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateTacografo'])
                    ->moduleAbility('edit')
                    ->name('tacografos.update');
                Route::delete('tacografos/{tacografo}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyTacografo'])
                    ->moduleAbility('delete')
                    ->name('tacografos.destroy');

                // Pneus (aba do veículo: mapa de posições + montagem/rodízio/desmontagem)
                Route::get('veiculos/{veiculo}/pneus/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listPneusVeiculo'])
                    ->name('veiculos.pneus.list');
                Route::put('veiculos/{veiculo}/pneus/config', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'salvarConfigPneus'])
                    ->moduleAbility('edit')
                    ->name('veiculos.pneus.config');
                Route::post('veiculos/{veiculo}/pneus/montar', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'montarPneu'])
                    ->moduleAbility('edit')
                    ->name('veiculos.pneus.montar');
                Route::post('veiculos/{veiculo}/pneus/desmontar', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'desmontarPneu'])
                    ->moduleAbility('edit')
                    ->name('veiculos.pneus.desmontar');
                Route::post('veiculos/{veiculo}/pneus/rodiziar', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'rodiziarPneu'])
                    ->moduleAbility('edit')
                    ->name('veiculos.pneus.rodiziar');
                Route::post('veiculos/{veiculo}/pneus/trocar', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'trocarPneu'])
                    ->moduleAbility('edit')
                    ->name('veiculos.pneus.trocar');

                // Listagem paginada (GET JSON): busca as-you-type + filtro obsoletos
                Route::get('veiculos/{veiculo}/docs-legais/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listDocsLegais'])
                    ->name('veiculos.docs-legais.list');
                Route::post('veiculos/{veiculo}/docs-legais', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeDocLegal'])
                    ->moduleAbility('create')
                    ->name('veiculos.docs-legais.store');
                Route::put('docs-legais/{doc}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateDocLegal'])
                    ->moduleAbility('edit')
                    ->name('docs-legais.update');
                Route::patch('docs-legais/{doc}/obsoleto', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'toggleObsoletoDocLegal'])
                    ->moduleAbility('edit')
                    ->name('docs-legais.obsoleto');
                Route::delete('docs-legais/{doc}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyDocLegal'])
                    ->moduleAbility('delete')
                    ->name('docs-legais.destroy');

                Route::get('veiculos/{veiculo}/docs-tecnicos/list', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'listDocsTecnicos'])
                    ->name('veiculos.docs-tecnicos.list');
                Route::post('veiculos/{veiculo}/docs-tecnicos', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'storeDocTecnico'])
                    ->moduleAbility('create')
                    ->name('veiculos.docs-tecnicos.store');
                Route::put('docs-tecnicos/{doc}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'updateDocTecnico'])
                    ->moduleAbility('edit')
                    ->name('docs-tecnicos.update');
                Route::patch('docs-tecnicos/{doc}/obsoleto', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'toggleObsoletoDocTecnico'])
                    ->moduleAbility('edit')
                    ->name('docs-tecnicos.obsoleto');
                Route::delete('docs-tecnicos/{doc}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'destroyDocTecnico'])
                    ->moduleAbility('delete')
                    ->name('docs-tecnicos.destroy');

                // Anexos privados das abas (PDF/imagem).
                Route::get('anexos/{tipo}/{id}', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'viewAnexo'])
                    ->where('tipo', 'manutencao|os-preventiva|ipva|seguro|doc-legal|doc-tecnico')
                    ->name('anexos.view');

                // Caderno Histórico de Manutenção (timeline read-only)
                Route::get('veiculos/{veiculo}/historico-mnt', [\App\Http\Controllers\Admin\Frota\VeiculoController::class, 'historicoMnt'])
                    ->name('veiculos.historico-mnt');

                // Veiculos — CRUD completo (com show)
                Route::resource('veiculos', \App\Http\Controllers\Admin\Frota\VeiculoController::class);

                // Locacoes — vinculo veiculo<->funcionario por obra
                require __DIR__.'/romaneios.php';
                Route::post('locacoes/mapas/endereco', [\App\Http\Controllers\Admin\Frota\MovementMapController::class, 'geocode'])
                    ->moduleAbility('view')->middleware('throttle:20,1')->name('locacoes.mapas.endereco');
                Route::post('locacoes/mapas/rota', [\App\Http\Controllers\Admin\Frota\MovementMapController::class, 'route'])
                    ->moduleAbility('view')->middleware('throttle:20,1')->name('locacoes.mapas.rota');
                // show() recebe o {veiculo} (não a locação) e devolve o histórico
                Route::get('locacoes/veiculo/{veiculo}',                   [\App\Http\Controllers\Admin\Frota\VeiculoLocacaoController::class, 'show'])
                    ->name('locacoes.show');
                Route::get('locacoes/ajax/veiculo',                        [\App\Http\Controllers\Admin\Frota\VeiculoLocacaoController::class, 'pesquisarVeiculo'])
                    ->name('locacoes.pesquisar-veiculo');
                Route::get('locacoes/ajax/condutor',                       [\App\Http\Controllers\Admin\Frota\VeiculoLocacaoController::class, 'pesquisarCondutor'])
                    ->name('locacoes.pesquisar-condutor');
                Route::get('locacoes/funcionario/{funcionario}/foto',      [\App\Http\Controllers\Admin\Frota\VeiculoLocacaoController::class, 'funcionarioFoto'])
                    ->name('locacoes.funcionario-foto');
                Route::resource('locacoes', \App\Http\Controllers\Admin\Frota\VeiculoLocacaoController::class)
                    ->parameters(['locacoes' => 'locacao'])
                    ->except(['show']);

                // Modelos de checklist (catalogo)
                Route::post('checklists/{checklist}/duplicar', [\App\Http\Controllers\Admin\Frota\VeiculoChecklistController::class, 'duplicar'])
                    ->moduleAbility('create')
                    ->name('checklists.duplicar');
                Route::resource('checklists', \App\Http\Controllers\Admin\Frota\VeiculoChecklistController::class)
                    ->except(['show']);

                // Itens de checklist (nested em checklists)
                Route::resource('checklists.itens', \App\Http\Controllers\Admin\Frota\VeiculoChecklistItemController::class)
                    ->only(['index', 'store', 'update', 'destroy'])
                    ->parameters(['itens' => 'item']);

                // Execucoes de checklist (auditoria do que o mobile enviou)
                Route::resource('checklist-execucoes', \App\Http\Controllers\Admin\Frota\VeiculoChecklistServicoController::class)
                    ->parameters(['checklist-execucoes' => 'execucao'])
                    ->only(['index', 'show', 'destroy']);

                // Abastecimentos
                Route::resource('abastecimentos', \App\Http\Controllers\Admin\Frota\VeiculoAbastecimentoController::class)
                    ->except(['show']);

                // Diario de Bordo — mobile cria, admin lista/edita/remove
                Route::resource('diario', \App\Http\Controllers\Admin\Frota\VeiculoDiarioBordoController::class)
                    ->only(['index', 'show', 'update', 'destroy']);

                // Horimetros — somente listagem e remocao (criados pelo mobile)
                Route::resource('horimetros', \App\Http\Controllers\Admin\Frota\VeiculoHorimetroController::class)
                    ->only(['index', 'destroy']);

                // Hodometros / Quilometragem — mesma logica de horimetros
                Route::resource('quilometragem', \App\Http\Controllers\Admin\Frota\VeiculoQuilometragemController::class)
                    ->only(['index', 'destroy']);

                // Preventivas (catalogo + execucoes)
                Route::post('preventivas/{preventiva}/duplicar', [\App\Http\Controllers\Admin\Frota\VeiculoPreventivaController::class, 'duplicar'])
                    ->moduleAbility('create')
                    ->name('preventivas.duplicar');
                Route::resource('preventivas', \App\Http\Controllers\Admin\Frota\VeiculoPreventivaController::class);

                // Pneus: alertas e regras (antes do resource, senão "alertas" vira o id de um pneu)
                Route::get('pneus/painel', [\App\Http\Controllers\Admin\Frota\PneuPainelController::class, 'index'])->moduleAbility('list')->name('pneus.painel');
                Route::get('pneus/indicadores', [\App\Http\Controllers\Admin\Frota\PneuIndicadorController::class, 'index'])->moduleAbility('list')->name('pneus.indicadores.index');
                Route::get('pneus/indicadores/exportar', [\App\Http\Controllers\Admin\Frota\PneuIndicadorController::class, 'exportar'])->moduleAbility('view')->middleware('throttle:20,1')->name('pneus.indicadores.exportar');
                Route::get('pneus/alertas', [\App\Http\Controllers\Admin\Frota\PneuAlertaController::class, 'index'])->moduleAbility('list')->name('pneus.alertas.index');
                Route::post('pneus/alertas/reconhecer', [\App\Http\Controllers\Admin\Frota\PneuAlertaController::class, 'reconhecer'])->moduleAbility('edit')->name('pneus.alertas.reconhecer');
                Route::post('pneus/alertas/avaliar', [\App\Http\Controllers\Admin\Frota\PneuAlertaController::class, 'avaliar'])->moduleAbility('edit')->name('pneus.alertas.avaliar');
                Route::post('pneus/alertas/testar-email', [\App\Http\Controllers\Admin\Frota\PneuAlertaController::class, 'testar'])->moduleAbility('edit')->middleware('throttle:6,1')->name('pneus.alertas.testar');
                Route::post('pneus/alertas/envios/{envio}/reenviar', [\App\Http\Controllers\Admin\Frota\PneuAlertaController::class, 'reenviar'])->moduleAbility('edit')->middleware('throttle:12,1')->name('pneus.alertas.reenviar');
                Route::get('pneus/registro', [\App\Http\Controllers\Admin\Frota\PneuRegistroController::class, 'index'])->moduleAbility('list')->name('pneus.registro.index');
                Route::get('pneus/diagnostico', [\App\Http\Controllers\Admin\Frota\PneuDiagnosticoController::class, 'index'])->moduleAbility('list')->name('pneus.diagnostico.index');
                Route::post('pneus/diagnostico/{pneu}', [\App\Http\Controllers\Admin\Frota\PneuDiagnosticoController::class, 'corrigir'])->whereNumber('pneu')->moduleAbility('edit')->name('pneus.diagnostico.corrigir');
                Route::get('pneus/regras', [\App\Http\Controllers\Admin\Frota\PneuRegraController::class, 'index'])->moduleAbility('list')->name('pneus.regras.index');
                Route::put('pneus/regras', [\App\Http\Controllers\Admin\Frota\PneuRegraController::class, 'update'])->moduleAbility('edit')->name('pneus.regras.update');
                Route::post('pneus/regras/medidas', [\App\Http\Controllers\Admin\Frota\PneuRegraController::class, 'salvarMedida'])->moduleAbility('edit')->name('pneus.regras.medida');
                Route::delete('pneus/regras/medidas/{regra}', [\App\Http\Controllers\Admin\Frota\PneuRegraController::class, 'excluirMedida'])->moduleAbility('edit')->name('pneus.regras.medida.excluir');

                // Pneus (catálogo + ficha + ações de ciclo de vida)
                Route::post('pneus/{pneu}/recapar',     [\App\Http\Controllers\Admin\Frota\PneuController::class, 'recapar'])->moduleAbility('edit')->name('pneus.recapar');
                Route::post('pneus/{pneu}/consertar',   [\App\Http\Controllers\Admin\Frota\PneuController::class, 'consertar'])->moduleAbility('edit')->name('pneus.consertar');
                Route::post('pneus/{pneu}/sucatear',    [\App\Http\Controllers\Admin\Frota\PneuController::class, 'sucatear'])->moduleAbility('edit')->name('pneus.sucatear');
                Route::post('pneus/{pneu}/inspecionar', [\App\Http\Controllers\Admin\Frota\PneuController::class, 'inspecionar'])->moduleAbility('edit')->name('pneus.inspecionar');
                Route::patch('pneus/{pneu}/movimentacoes/{movimentacao}/medicao', [\App\Http\Controllers\Admin\Frota\PneuController::class, 'corrigirMedicao'])->whereNumber('movimentacao')->moduleAbility('edit')->name('pneus.medicao');
                Route::resource('pneus', \App\Http\Controllers\Admin\Frota\PneuController::class);

                // Defeitos 3D — o defeito é apontado na peça do modelo 3D do veículo.
                // Módulo frota.defeitos-3d: apontar e acompanhar; também libera o arquivo e os nomes das peças.
                Route::prefix('defeitos-3d')->name('defeitos-3d.')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'index'])->name('index');
                    Route::post('/', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'store'])->name('store');
                    Route::get('{defeito}', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'show'])->whereNumber('defeito')->name('show');
                    Route::patch('{defeito}', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'update'])->whereNumber('defeito')->name('update');
                    Route::post('{defeito}/manutencao', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'gerarManutencao'])
                        ->whereNumber('defeito')->moduleAbility('edit')->name('manutencao');
                    Route::post('{defeito}/manutencao/usar', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'usarManutencao'])
                        ->whereNumber('defeito')->moduleAbility('edit')->name('manutencao.usar');
                    Route::post('{defeito}/comentarios', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'comentar'])
                        ->whereNumber('defeito')->moduleAbility('edit')->name('comentar');
                    Route::get('veiculo/{veiculo}', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'doVeiculo'])->whereNumber('veiculo')->moduleAbility('list')->name('veiculo');
                    Route::post('{defeito}/fotos', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'guardarFoto'])->whereNumber('defeito')->moduleAbility('edit')->name('fotos.store');
                    Route::get('{defeito}/fotos/{foto}', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'foto'])->whereNumber(['defeito', 'foto'])->moduleAbility('view')->name('fotos.show');
                    Route::delete('{defeito}/fotos/{foto}', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'removerFoto'])->whereNumber(['defeito', 'foto'])->moduleAbility('delete')->name('fotos.destroy');
                    Route::post('avisos/testar', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'testarAviso'])->moduleAbility('edit')->name('avisos.testar');
                    Route::put('prazos', [\App\Http\Controllers\Admin\Frota\Defeito3DController::class, 'prazos'])->moduleAbility('edit')->name('prazos');
                    Route::get('modelos/{modelo3d}/arquivo', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'arquivo'])
                        ->whereNumber('modelo3d')->moduleAbility('view')->name('modelos.arquivo');
                    Route::get('modelos/{modelo3d}/chave', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'chave'])
                        ->whereNumber('modelo3d')->moduleAbility('view')->name('modelos.chave');
                    Route::get('modelos/{modelo3d}/pecas', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'pecas'])
                        ->whereNumber('modelo3d')->moduleAbility('view')->name('modelos.pecas');
                });
                // Módulo frota.modelos-3d: biblioteca de modelos (padrão + da empresa).
                Route::prefix('modelos-3d')->name('modelos-3d.')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'index'])->name('index');
                    Route::post('/', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'store'])->name('store');
                    // O mesmo arquivo da rota de Defeitos 3D, para quem só tem o módulo da biblioteca.
                    Route::get('{modelo3d}/arquivo', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'arquivo'])
                        ->whereNumber('modelo3d')->moduleAbility('view')->name('arquivo');
                    Route::get('{modelo3d}/chave', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'chave'])
                        ->whereNumber('modelo3d')->moduleAbility('view')->name('chave');
                    Route::put('{modelo3d}/pecas', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'salvarPecas'])
                        ->whereNumber('modelo3d')->moduleAbility('edit')->name('pecas.update');
                    Route::delete('{modelo3d}', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'destroy'])->whereNumber('modelo3d')->name('destroy');
                });
                // Vínculo veículo → modelo 3D (permissão de editar veículos).
                Route::put('veiculos/{veiculo}/modelo-3d', [\App\Http\Controllers\Admin\Frota\Modelo3DController::class, 'vincularVeiculo'])
                    ->moduleAbility('edit')->name('veiculos.modelo-3d');

                // Lookups (cadastros auxiliares: categorias, subcategorias, marcas, modelos, tipos)
                Route::resource('categorias', \App\Http\Controllers\Admin\Frota\VeiculoCategoriaController::class)
                    ->only(['index', 'store', 'update', 'destroy']);
                Route::resource('subcategorias', \App\Http\Controllers\Admin\Frota\VeiculoSubCategoriaController::class)
                    ->only(['index', 'store', 'update', 'destroy']);
                Route::resource('marcas', \App\Http\Controllers\Admin\Frota\MarcaMaquinaController::class)
                    ->only(['index', 'store', 'update', 'destroy']);
                Route::resource('modelos', \App\Http\Controllers\Admin\Frota\ModeloMaquinaController::class)
                    ->only(['index', 'store', 'update', 'destroy']);
                Route::resource('tipos', \App\Http\Controllers\Admin\Frota\TiposVeiculoController::class)
                    ->only(['index', 'store', 'update', 'destroy']);
            });

            /*
            |------------------------------------------------------------------
            | Estoque (admin)
            |------------------------------------------------------------------
            | URLs base:  /admin/estoque/...
            | RouteNames: admin.estoque.*
            |
            | Controllers em App\Http\Controllers\Admin\Estoque.
            | Módulo de controle de estoque por obra (FASE 2 — catálogo).
            | Próximas fases: movimentações, requisições, inventário.
            |------------------------------------------------------------------
            */
            Route::prefix('estoque')->name('admin.estoque.')->group(function () {
                // Categorias — árvore via parent_id (CRUD inline)
                Route::post('categorias/{categoria}/mover', [\App\Http\Controllers\Admin\Estoque\CategoriaController::class, 'mover'])
                    ->name('categorias.mover');
                Route::resource('categorias', \App\Http\Controllers\Admin\Estoque\CategoriaController::class)
                    ->only(['index', 'store', 'update', 'destroy']);

                // Produtos — catálogo completo com foto, SKU, categoria, fornecedor padrão
                Route::resource('produtos', \App\Http\Controllers\Admin\Estoque\ProdutoController::class);

                // Movimentações — entrada / saída / transferência (FASE 3)
                // Endpoints AJUX para o form precisam vir ANTES do resource
                Route::get('movimentacoes/buscar-produtos', [\App\Http\Controllers\Admin\Estoque\MovimentacaoController::class, 'buscarProdutos'])
                    ->name('movimentacoes.buscar-produtos');
                Route::get('movimentacoes/saldo', [\App\Http\Controllers\Admin\Estoque\MovimentacaoController::class, 'saldoProdutoObra'])
                    ->name('movimentacoes.saldo');
                // Lotes disponíveis (FEFO) de EPI/calçado/EPC/uniforme para a SAÍDA
                Route::get('movimentacoes/lotes', [\App\Http\Controllers\Admin\Estoque\MovimentacaoController::class, 'lotesDisponiveis'])
                    ->name('movimentacoes.lotes');
                // Autocomplete de funcionários (retirante na SAÍDA) — FASE 7.A
                Route::get('movimentacoes/buscar-funcionarios', [\App\Http\Controllers\Admin\Estoque\MovimentacaoController::class, 'buscarFuncionarios'])
                    ->name('movimentacoes.buscar-funcionarios');

                // Fase 1 — Retirante = Funcionário (sem login), valida com senha_retirada
                Route::get('movimentacoes/buscar-funcionarios-retirada',
                    [\App\Http\Controllers\Admin\FuncionarioSenhaRetiradaController::class, 'buscar'])
                    ->name('movimentacoes.buscar-funcionarios-retirada');
                Route::post('movimentacoes/validar-funcionario',
                    [\App\Http\Controllers\Admin\FuncionarioSenhaRetiradaController::class, 'validarSenha'])
                    ->name('movimentacoes.validar-funcionario');
                Route::resource('movimentacoes', \App\Http\Controllers\Admin\Estoque\MovimentacaoController::class)
                    ->parameters(['movimentacoes' => 'movimentacao'])
                    ->only(['index', 'create', 'store', 'show', 'destroy']);

                /* -----------------------------------------------------------------
                 * Fase 2 — Telas dedicadas por tipo de movimentação.
                 * Cada uma usa o seu controller especializado mas todas voltam
                 * para `admin.estoque.movimentacoes.show` após criar (visão única).
                 * -----------------------------------------------------------------*/
                Route::resource('entradas', \App\Http\Controllers\Admin\Estoque\EntradaController::class)
                    ->only(['index', 'create', 'store']);
                // Detalhes/edição de uma entrada (movimentação ENTRADA)
                Route::get('entradas/{movimentacao}',      [\App\Http\Controllers\Admin\Estoque\EntradaController::class, 'show'])->name('entradas.show');
                Route::get('entradas/{movimentacao}/edit', [\App\Http\Controllers\Admin\Estoque\EntradaController::class, 'edit'])->name('entradas.edit');
                Route::put('entradas/{movimentacao}',      [\App\Http\Controllers\Admin\Estoque\EntradaController::class, 'update'])->name('entradas.update');
                Route::resource('saidas',  \App\Http\Controllers\Admin\Estoque\SaidaController::class)
                    ->only(['index', 'create', 'store']);
                // Detalhes/edição de uma saída (movimentação SAIDA)
                Route::get('saidas/{movimentacao}',      [\App\Http\Controllers\Admin\Estoque\SaidaController::class, 'show'])->name('saidas.show');
                Route::get('saidas/{movimentacao}/edit', [\App\Http\Controllers\Admin\Estoque\SaidaController::class, 'edit'])->name('saidas.edit');
                Route::put('saidas/{movimentacao}',      [\App\Http\Controllers\Admin\Estoque\SaidaController::class, 'update'])->name('saidas.update');
                Route::resource('transferencias', \App\Http\Controllers\Admin\Estoque\TransferenciaController::class)
                    ->only(['index', 'create', 'store']);

                /* -----------------------------------------------------------------
                 * Saldos por obra — listagem completa do catálogo × obra.
                 * -----------------------------------------------------------------*/
                Route::get('saldos',          [\App\Http\Controllers\Admin\Estoque\SaldoController::class, 'index'])->name('saldos.index');
                Route::get('saldos/exportar', [\App\Http\Controllers\Admin\Estoque\SaldoController::class, 'exportar'])->name('saldos.exportar');

                /* -----------------------------------------------------------------
                 * Fase 3 — Retirada rápida (scanner de código de barras / QR).
                 * -----------------------------------------------------------------*/
                Route::get('retirada-rapida',
                    [\App\Http\Controllers\Admin\Estoque\RetiradaRapidaController::class, 'index'])
                    ->name('retirada-rapida.index');
                Route::get('retirada-rapida/produto-por-codigo',
                    [\App\Http\Controllers\Admin\Estoque\RetiradaRapidaController::class, 'produtoPorCodigo'])
                    ->name('retirada-rapida.produto-por-codigo');
                Route::post('retirada-rapida',
                    [\App\Http\Controllers\Admin\Estoque\RetiradaRapidaController::class, 'store'])
                    ->name('retirada-rapida.store');

                /* -----------------------------------------------------------------
                 * Fase 4 — Comprovantes HTML imprimíveis (sem dependência externa).
                 * -----------------------------------------------------------------*/
                Route::get('comprovantes/movimentacao/{movimentacao}',
                    [\App\Http\Controllers\Admin\Estoque\ComprovanteController::class, 'movimentacao'])
                    ->name('comprovantes.movimentacao');
                Route::get('comprovantes/lote',
                    [\App\Http\Controllers\Admin\Estoque\ComprovanteController::class, 'lote'])
                    ->name('comprovantes.lote');
                Route::get('comprovantes/devolucao/{devolucao}',
                    [\App\Http\Controllers\Admin\Estoque\ComprovanteController::class, 'devolucao'])
                    ->name('comprovantes.devolucao');

                // Devolução rápida (Fase 2) — antes do resource para não ser engolido
                Route::get('devolucoes/saidas', [\App\Http\Controllers\Admin\Estoque\DevolucaoController::class, 'saidas'])
                    ->moduleAbility('create')->name('devolucoes.saidas');
                Route::get('devolucoes/rapida',
                    [\App\Http\Controllers\Admin\Estoque\DevolucaoController::class, 'rapidaCreate'])
                    ->name('devolucoes.rapida.create');
                Route::post('devolucoes/rapida',
                    [\App\Http\Controllers\Admin\Estoque\DevolucaoController::class, 'rapidaStore'])
                    ->name('devolucoes.rapida.store');

                // Requisições — fluxo aprovação (FASE 4)
                // RASCUNHO → ENVIADA → APROVADA → ATENDIDA (ou REJEITADA/CANCELADA)
                Route::post('requisicoes/{requisicao}/enviar',   [\App\Http\Controllers\Admin\Estoque\RequisicaoController::class, 'enviar'])->name('requisicoes.enviar');
                Route::post('requisicoes/{requisicao}/aprovar',  [\App\Http\Controllers\Admin\Estoque\RequisicaoController::class, 'aprovar'])->name('requisicoes.aprovar');
                Route::post('requisicoes/{requisicao}/rejeitar', [\App\Http\Controllers\Admin\Estoque\RequisicaoController::class, 'rejeitar'])->name('requisicoes.rejeitar');
                Route::post('requisicoes/{requisicao}/atender',  [\App\Http\Controllers\Admin\Estoque\RequisicaoController::class, 'atender'])->name('requisicoes.atender');
                Route::post('requisicoes/{requisicao}/cancelar', [\App\Http\Controllers\Admin\Estoque\RequisicaoController::class, 'cancelar'])->name('requisicoes.cancelar');
                Route::resource('requisicoes', \App\Http\Controllers\Admin\Estoque\RequisicaoController::class)
                    ->parameters(['requisicoes' => 'requisicao']);

                // Inventários — contagem física + ajustes (FASE 5)
                Route::post('inventarios/{inventario}/fechar',   [\App\Http\Controllers\Admin\Estoque\InventarioController::class, 'fechar'])->name('inventarios.fechar');
                Route::post('inventarios/{inventario}/cancelar', [\App\Http\Controllers\Admin\Estoque\InventarioController::class, 'cancelar'])->name('inventarios.cancelar');
                Route::put('inventarios/{inventario}/itens/{item}', [\App\Http\Controllers\Admin\Estoque\InventarioController::class, 'atualizarItem'])->name('inventarios.itens.update');
                Route::post('inventarios/{inventario}/itens/lote', [\App\Http\Controllers\Admin\Estoque\InventarioController::class, 'atualizarLote'])->name('inventarios.itens.lote');
                Route::resource('inventarios', \App\Http\Controllers\Admin\Estoque\InventarioController::class)
                    ->only(['index', 'create', 'store', 'show']);

                // Status biométrico de qualquer user — usado pela tela de SAÍDA
                // Sai do grupo (nome direto sem prefix admin.estoque.) usando ->name('admin.biometria.status')
                Route::get('biometria/status/{userId}', [\App\Http\Controllers\Admin\BiometriaController::class, 'statusUsuario'])
                    ->name('admin.biometria.status')->withoutMiddleware([]);

                // Cadastro de biometria de TERCEIROS (almoxarife cadastra digital
                // de outros funcionários presencialmente no terminal do almoxarifado).
                // Estão dentro do grupo estoque, então o prefixo do nome vira
                // automaticamente "admin.estoque." — declaramos só a parte específica.
                Route::get('biometria-funcionarios',
                    [\App\Http\Controllers\Admin\BiometriaController::class, 'funcionariosIndex'])
                    ->name('biometria-funcionarios.index');
                Route::post('biometria-funcionarios/{funcionario}/options',
                    [\App\Http\Controllers\Admin\BiometriaController::class, 'funcionarioOptions'])
                    ->name('biometria-funcionarios.options');
                Route::post('biometria-funcionarios/{funcionario}/register',
                    [\App\Http\Controllers\Admin\BiometriaController::class, 'funcionarioRegister'])
                    ->name('biometria-funcionarios.register');
                Route::delete('biometria-funcionarios/{funcionario}/credenciais/{credentialId}',
                    [\App\Http\Controllers\Admin\BiometriaController::class, 'funcionarioRevogarCredencial'])
                    ->name('biometria-funcionarios.credencial.destroy');

                // Devoluções internas (FASE 7.B)
                Route::post('devolucoes/{devolucao}/aprovar',  [\App\Http\Controllers\Admin\Estoque\DevolucaoController::class, 'aprovar'])->name('devolucoes.aprovar');
                Route::post('devolucoes/{devolucao}/rejeitar', [\App\Http\Controllers\Admin\Estoque\DevolucaoController::class, 'rejeitar'])->name('devolucoes.rejeitar');
                Route::resource('devolucoes', \App\Http\Controllers\Admin\Estoque\DevolucaoController::class)
                    ->only(['index', 'create', 'store', 'show'])
                    ->parameters(['devolucoes' => 'devolucao']);

                // Gestão de almoxarifes (aprovadores de devolução) — FASE 7.B+
                Route::get('almoxarifes',           [\App\Http\Controllers\Admin\Estoque\AlmoxarifeController::class, 'index'])->name('almoxarifes.index');
                Route::post('almoxarifes/toggle',   [\App\Http\Controllers\Admin\Estoque\AlmoxarifeController::class, 'toggle'])->name('almoxarifes.toggle');
                Route::post('almoxarifes/bulk',     [\App\Http\Controllers\Admin\Estoque\AlmoxarifeController::class, 'bulkSync'])->name('almoxarifes.bulk');

                // Sincronização do catálogo Leroy Merlin (scraping externo via fila)
                // status (GET) vem antes pra não colidir com nada; iniciar (POST) dispara o job.
                Route::get('sincronizacao-leroy/status',  [\App\Http\Controllers\Admin\Estoque\SincronizacaoLeroyController::class, 'status'])->name('sincronizacao-leroy.status');
                Route::post('sincronizacao-leroy/iniciar', [\App\Http\Controllers\Admin\Estoque\SincronizacaoLeroyController::class, 'iniciar'])->name('sincronizacao-leroy.iniciar');
                Route::post('sincronizacao-leroy/cancelar', [\App\Http\Controllers\Admin\Estoque\SincronizacaoLeroyController::class, 'cancelar'])->name('sincronizacao-leroy.cancelar');
                Route::get('sincronizacao-leroy',         [\App\Http\Controllers\Admin\Estoque\SincronizacaoLeroyController::class, 'index'])->name('sincronizacao-leroy.index');

                // Ponte: importar catálogo Leroy -> estoque_produtos (operacional, global)
                Route::get('importacao/status',  [\App\Http\Controllers\Admin\Estoque\ImportacaoEstoqueController::class, 'status'])->name('importacao.status');
                Route::post('importacao/iniciar', [\App\Http\Controllers\Admin\Estoque\ImportacaoEstoqueController::class, 'iniciar'])->name('importacao.iniciar');
                Route::post('importacao/cancelar', [\App\Http\Controllers\Admin\Estoque\ImportacaoEstoqueController::class, 'cancelar'])->name('importacao.cancelar');
                Route::get('importacao',         [\App\Http\Controllers\Admin\Estoque\ImportacaoEstoqueController::class, 'index'])->name('importacao.index');

                // Relatórios gerenciais (FASE 6)
                Route::prefix('relatorios')->name('relatorios.')->group(function () {
                    Route::get('/',                  [\App\Http\Controllers\Admin\Estoque\RelatorioController::class, 'hub'])->name('hub');
                    Route::get('/consumo-por-obra',  [\App\Http\Controllers\Admin\Estoque\RelatorioController::class, 'consumoPorObra'])->name('consumo-por-obra');
                    Route::get('/top-produtos',      [\App\Http\Controllers\Admin\Estoque\RelatorioController::class, 'topProdutos'])->name('top-produtos');
                    Route::get('/valor-estoque',     [\App\Http\Controllers\Admin\Estoque\RelatorioController::class, 'valorEstoque'])->name('valor-estoque');
                    Route::get('/giro-estoque',      [\App\Http\Controllers\Admin\Estoque\RelatorioController::class, 'giroEstoque'])->name('giro-estoque');
                });
            });

            // =================================================================
            // TCPO — catálogo de composições/insumos (PINI). Referência global.
            // Somente leitura; populado por tcpo:importar-csv / tcpo:importar-dump.
            // =================================================================
            Route::prefix('tcpo')->name('admin.tcpo.')->group(function () {
                Route::get('composicoes',               [\App\Http\Controllers\Admin\Tcpo\ComposicaoController::class, 'index'])->name('composicoes.index');
                Route::get('composicoes/exportar',      [\App\Http\Controllers\Admin\Tcpo\ComposicaoController::class, 'exportarCsv'])->name('composicoes.export');
                Route::get('composicoes/exportar-xlsx', [\App\Http\Controllers\Admin\Tcpo\ComposicaoController::class, 'exportarXlsxBase'])->name('composicoes.export-xlsx');
                Route::get('composicoes/{composicao}',  [\App\Http\Controllers\Admin\Tcpo\ComposicaoController::class, 'show'])->name('composicoes.show');
                Route::get('insumos',                   [\App\Http\Controllers\Admin\Tcpo\InsumoController::class, 'index'])->name('insumos.index');
            });

            Route::prefix('configuracao/blog')->group(function () {
                // -----------------------------------------------------------------
                // POSTS  (admin.posts.*)
                // URL base: /admin/configuracao/blog
                // -----------------------------------------------------------------
                Route::get('/',                             [PostController::class, 'index'])->name('admin.posts.index');
                Route::get('/create',                       [PostController::class, 'create'])->name('admin.posts.create');
                Route::post('/store',                       [PostController::class, 'store'])->name('admin.posts.store');
                Route::get('/show/{post}',                  [PostController::class, 'show'])->name('admin.posts.show');
                Route::get('/edit/{post}',                  [PostController::class, 'edit'])->name('admin.posts.edit');
                Route::put('/update/{post}',                [PostController::class, 'update'])->name('admin.posts.update');
                Route::delete('/destroy/{post}',            [PostController::class, 'destroy'])->name('admin.posts.destroy');
            });

            // -----------------------------------------------------------------
            // CATEGORIAS  (admin.blog.categories.*)
            // URL: /admin/configuracao/blog/categorias/...
            // -----------------------------------------------------------------
            Route::prefix('blog/categorias')->group(function () {
                Route::get('categorias',                [AdminCategoryController::class, 'index'])->name('admin.blog.categories.index');
                Route::get('/create',                   [AdminCategoryController::class, 'create'])->name('admin.blog.categories.create');
                Route::get('/edit/{category}',          [AdminCategoryController::class, 'edit'])->name('admin.blog.categories.edit');
                Route::post('/store',                   [AdminCategoryController::class, 'store'])->name('admin.blog.categories.store');
                Route::put('/update/{category}',        [AdminCategoryController::class, 'update'])->name('admin.blog.categories.update');
                Route::delete('/destroy/{category}',    [AdminCategoryController::class, 'destroy'])->name('admin.blog.categories.destroy');
            });

            // -----------------------------------------------------------------
            // TAGS  (admin.blog.tags.*)
            // URL: /admin/configuracao/blog/tags/...
            // -----------------------------------------------------------------
            Route::prefix('blog/tags')->group(function () {
                Route::get('/',                         [AdminTagController::class, 'index'])->name('admin.blog.tags.index');
                Route::get('/create',                   [AdminTagController::class, 'create'])->name('admin.blog.tags.create');
                Route::get('/edit/{tag}',               [AdminTagController::class, 'edit'])->name('admin.blog.tags.edit');
                Route::post('/store',                   [AdminTagController::class, 'store'])->name('admin.blog.tags.store');
                Route::put('/update/{tag}',             [AdminTagController::class, 'update'])->name('admin.blog.tags.update');
                Route::delete('/destroy/{tag}',         [AdminTagController::class, 'destroy'])->name('admin.blog.tags.destroy');
            });
        });

    Route::prefix('admin/posts/{post}/images')->name('admin.posts.images.')
        ->middleware('module.access')->group(function () {
        Route::post('/', [PostImageController::class, 'store'])->moduleAbility('edit')->name('store');
        Route::patch('/order', [PostImageController::class, 'order'])->moduleAbility('edit')->name('order');
        Route::patch('/cover', [PostImageController::class, 'cover'])->moduleAbility('edit')->name('cover');
        Route::delete('/{image}', [PostImageController::class, 'destroy'])->moduleAbility('edit')->name('destroy');
    });

});
