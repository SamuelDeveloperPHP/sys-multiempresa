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
        try { return $this->handleContext($request, $next); }
        finally {
            $request->attributes->remove('operational_context');
            $request->attributes->remove('active_branch_id');
        }
    }

    private function handleContext(Request $request, Closure $next): Response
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

        $branch = session('current_obra_id');
        if ($branch && !\App\Helpers\ObraContext::userCanAccess((int)$branch)) {
            session()->forget('current_obra_id');
            abort(403, 'O acesso à filial foi alterado. Selecione novamente a empresa ou filial.');
        }
        $request->attributes->set('operational_context', true);
        $request->attributes->set('active_branch_id', $branch ? (int)$branch : null);
        $key = \App\Support\OperationalContext::key();
        if ($request->hasHeader('X-Operational-Context') && $request->header('X-Operational-Context') !== $key) {
            if ($request->header('X-Inertia')) return \Inertia\Inertia::location(route('dashboard'));
            return response()->json(['code' => 'operational_context_changed', 'message' => 'O contexto mudou. Recarregue o sistema antes de continuar.'], 409);
        }
        if ($request->is('admin/frota/*', 'admin/estoque/*', 'admin/cadastros/funcionarios*')) {
            $companyInput = $request->input('company_id');
            if ($companyInput && (int)$companyInput !== CompanyContext::id()) throw \Illuminate\Validation\ValidationException::withMessages(['company_id' => 'Troque a empresa ativa antes de operar nesta empresa.']);
            if ($branch) {
                $fields = $request->is('admin/frota/locacoes*') ? ['id_obraDestino'] : ['obra_id','id_obra','id_obraDestino','obra_origem_id','obra_destino_id','filial_id'];
                foreach ($fields as $field) {
                    if ($request->filled($field) && (string)$request->input($field) !== (string)$branch) throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Selecione essa filial como contexto ativo antes de continuar.']);
                }
            }
        }

        if ($request->is('mobile/*', 'api/mobile/*') && $request->user()) {
            $context = $request->user()->getKey().':'.CompanyContext::id().($branch ? ':'.$branch : '');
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
