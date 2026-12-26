<?php

namespace App\Http\Middleware;

use App\Helpers\CompanyContext;
use App\Support\AuditRecorder;
use Closure;
use Illuminate\Http\Request;
use Throwable;

class RequestActivityLogger
{
    public function handle(Request $request, Closure $next)
    {
        // Captura antes do logout/limpeza de sessão.
        $userId = $request->user()?->id;
        $companyId = CompanyContext::id();
        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $status = $exception instanceof \Illuminate\Validation\ValidationException ? 422
                : ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $exception->getStatusCode() : 500);
            $this->record($request, $userId, $companyId, $status);
            throw $exception;
        }
        $this->record($request, $userId, $companyId, $response->getStatusCode());

        return $response;
    }

    private function record(Request $request, ?int $userId, ?int $companyId, int $status): void
    {
        // O envio automático de erros não é ação do usuário.
        if ($request->isMethodSafe() || $request->routeIs('erros.registrar') || ! ($userId ?? $request->user()?->id)) {
            return;
        }
        // Erros de validação são redirecionados pelo Laravel com status 302.
        $newFlash = $request->hasSession() ? $request->session()->get('_flash.new', []) : [];
        $failed = $status >= 400 || array_intersect(['errors', 'error'], $newFlash) !== [];
        AuditRecorder::record($failed ? 'request_failed' : 'request_completed', [
            'user_id' => $userId ?? $request->user()?->id,
            'company_id' => $companyId ?? CompanyContext::id(),
            'module' => 'requests',
            'description' => $request->method().' '.$request->path().' — HTTP '.$status,
            'after' => ['method' => $request->method(), 'status' => $status],
        ]);
    }
}
