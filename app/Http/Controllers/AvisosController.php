<?php

namespace App\Http\Controllers;

use App\Services\Frota\AvisosDefeitos3D;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Avisos do sino do painel. Consultado de tempos em tempos pela tela aberta, por
 * isso fica fora do module.access (que grava um log a cada acesso); cada aviso
 * confere a permissão do próprio módulo.
 */
class AvisosController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'defeitos3d' => AvisosDefeitos3D::resumo($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }
}
