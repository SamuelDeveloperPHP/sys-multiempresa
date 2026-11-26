<?php

namespace App\Http\Middleware;

use Closure;
use App\Helpers\CompanyContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanySelected
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $companyId = CompanyContext::id();
            if (!$companyId || !CompanyContext::userCanAccess($companyId)) {
                CompanyContext::clear();
                session()->forget('current_obra_id');

                // Sem empresa na sessão (ex.: logo após o login): assume a empresa
                // padrão do usuário em vez de exibir a tela de seleção. A troca de
                // empresa/obra continua disponível pelo menu.
                $default = CompanyContext::defaultFor($request->user());
                if ($default) {
                    CompanyContext::set($default);
                } elseif ($request->is('api/mobile/*') || $request->expectsJson()) {
                    return response()->json([
                        'status' => false,
                        'message' => 'Selecione uma empresa à qual você tenha acesso.',
                        'code' => 'company_context_required',
                    ], Response::HTTP_FORBIDDEN);
                } else {
                    return redirect()->route('companies.select');
                }
            }
        }

        if ($request->is('mobile/*', 'api/mobile/*') && $request->user()) {
            $context = $request->user()->getKey().':'.CompanyContext::id();
            if ($request->hasHeader('X-Mobile-Context') && $request->header('X-Mobile-Context') !== $context) {
                return response()->json(['code' => 'mobile_context_changed', 'message' => 'Sessão ou empresa alterada.'], 409);
            }
            $response = $next($request);
            $response->headers->set('X-Mobile-Context', $context);
            return $response;
        }
        return $next($request);
    }

}
