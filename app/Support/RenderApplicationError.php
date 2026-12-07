<?php

namespace App\Support;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RenderApplicationError
{
    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();
        if ($status === 419) {
            $message = 'Sua sessão expirou. Atualize a página antes de tentar novamente.';
            return $request->expectsJson()
                ? response()->json(['message' => $message], 419)
                : back()->with('warning', $message);
        }
        if ($status === 409 && $request->header('X-Inertia') && !$request->isMethodSafe()) {
            return back()->with('error', 'Esta ação não está disponível ou o registro mudou. Confira a versão atual antes de tentar novamente.');
        }
        if (! in_array($status, [403, 404, 405, 409, 429, 500, 502, 503], true)) {
            return $response;
        }
        // APIs não recebem HTML nem detalhes internos da exceção.
        if ($request->expectsJson()) {
            return $status >= 500
                ? response()->json(['message' => 'Não foi possível concluir a solicitação. Tente novamente em instantes.'], $status)
                : $response;
        }
        if ($status >= 500 && $request->header('X-Inertia') && ! $request->isMethodSafe()) {
            return back()->with('error', 'Não foi possível concluir a solicitação. Confira os dados antes de tentar novamente.');
        }
        // A página de erro não depende das consultas do menu ou da conexão com o banco.
        Inertia::flushShared();
        return Inertia::render('Error', ['status' => $status])
            ->toResponse($request)->setStatusCode($status);
    }
}
