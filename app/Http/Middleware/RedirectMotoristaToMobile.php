<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quando um usuário do tipo "motorista" tenta acessar rotas administrativas
 * (/, /dashboard, /admin/*, /companies/*), redireciona automaticamente
 * para /mobile/veiculos.
 *
 * Motoristas não devem ver a interface desktop — só o app mobile.
 */
class RedirectMotoristaToMobile
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->type === 'motorista') {
            $path = $request->path();
            $isMobile = str_starts_with($path, 'mobile')
                || str_starts_with($path, 'api/mobile')
                || str_starts_with($path, 'evidencias-frota/')
                || str_starts_with($path, 'logout')
                || in_array($path, ['companies/select', 'companies/set', 'obras/select', 'obras/set', 'obras/switch'], true)
                || str_starts_with($path, 'profile')
                || str_starts_with($path, 'sw.js')
                || str_starts_with($path, 'manifest.webmanifest')
                // WebAuthn / Biometria: necessário para motorista cadastrar/usar passkey
                || str_starts_with($path, 'webauthn')
                // Health check público: usado pelo useOnlineStatus do PWA
                || str_starts_with($path, 'health')
                // Erros do app do motorista
                || $path === 'registro-erros'
                // offline.html fallback do Workbox
                || $path === 'offline.html';

            if (!$isMobile) {
                // Se for uma chamada AJAX/JSON, devolve 403 (não redireciona)
                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Motoristas usam apenas o app mobile.',
                        'redirect' => '/mobile/veiculos',
                    ], 403);
                }
                return redirect('/mobile/veiculos');
            }
        }

        return $next($request);
    }
}
