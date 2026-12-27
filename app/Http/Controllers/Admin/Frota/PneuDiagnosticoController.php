<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use App\Support\OperationalContext;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Dados de pneus que se contradizem, com a correção quando o histórico permite saber a resposta. */
class PneuDiagnosticoController extends Controller
{
    private const POR_TIPO = 50;

    public function index(Request $request, DiagnosticoPneus $diagnostico): Response
    {
        $achados = $diagnostico->listar(CompanyContext::id(), filial: OperationalContext::branch())->groupBy('tipo');

        return Inertia::render('Admin/Frota/Pneus/Diagnostico', [
            'problemas' => collect(DiagnosticoPneus::TIPOS)->only($achados->keys())->map(fn ($t, $tipo) => [
                'tipo' => $tipo, 'titulo' => $t[0], 'explicacao' => $t[1], 'total' => $achados[$tipo]->count(), 'pneus' => $achados[$tipo]->take(self::POR_TIPO)->values(),
            ])->values(),
            'conferidos'  => collect(DiagnosticoPneus::TIPOS)->map(fn ($t) => $t[0])->values(),
            'pode_editar' => PneuAlertaController::podeEditar($request->user()),
        ]);
    }

    // O pneu vem como número, e não como model: ele pode ter sido removido.
    public function corrigir(Request $request, int $pneu, DiagnosticoPneus $diagnostico): RedirectResponse
    {
        $dados = $request->validate([
            'tipo'   => ['required', Rule::in(array_keys(DiagnosticoPneus::TIPOS))],
            'motivo' => 'required|string|min:5|max:255',
        ]);
        try {
            $feito = $diagnostico->corrigir(CompanyContext::id(), $pneu, $dados['tipo'], $dados['motivo'], $request->user()->email, PneuController::chave($request), OperationalContext::branch());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Correção feita: {$feito}.");
    }
}
