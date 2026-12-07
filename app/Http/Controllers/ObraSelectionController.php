<?php

namespace App\Http\Controllers;

use App\Helpers\CompanyContext;
use App\Helpers\ObraContext;
use App\Models\Obra;
use Illuminate\Http\Request;

/**
 * Controla o fluxo de seleção/troca de obra (análogo ao CompanyController::select/set).
 */
class ObraSelectionController extends Controller
{
    /** Tela de seleção de obra */
    public function select(Request $request)
    {
        return redirect()->route('companies.select');
    }

    /** Grava a obra escolhida na sessão */
    public function set(Request $request)
    {
        $previousContext = \App\Support\OperationalContext::key();
        $request->validate([
            'obra_id' => 'nullable|integer|exists:obras,id,deleted_at,NULL',
        ]);

        if (!$request->filled('obra_id')) {
            abort_unless(CompanyContext::id() && CompanyContext::userCanAccess(CompanyContext::id()), 403);
            ObraContext::clear();
            \App\Support\OperationalContext::flashChange($previousContext);
            return $this->dashboard($request, 'Visão geral da empresa selecionada.');
        }

        $obraId = (int) $request->obra_id;

        if (! ObraContext::userCanAccess($obraId)) {
            return back()->withErrors(['obra_id' => 'Você não tem acesso a esta filial.']);
        }

        ObraContext::set($obraId);
        \App\Support\OperationalContext::flashChange($previousContext);

        return $this->dashboard($request, 'Filial selecionada com sucesso.');
    }

    /** Troca de obra sem sair do admin */
    public function switch(Request $request)
    {
        $previousContext = \App\Support\OperationalContext::key();
        $request->validate([
            'obra_id' => 'nullable|integer|exists:obras,id,deleted_at,NULL',
        ]);

        if (!$request->filled('obra_id')) {
            abort_unless(CompanyContext::id() && CompanyContext::userCanAccess(CompanyContext::id()), 403);
            ObraContext::clear();
            \App\Support\OperationalContext::flashChange($previousContext);
            return $this->dashboard($request, 'Visão geral da empresa selecionada.');
        }

        $obraId = (int) $request->obra_id;

        if (! ObraContext::userCanAccess($obraId)) {
            return back()->withErrors(['obra_id' => 'Sem acesso a esta filial.']);
        }

        ObraContext::set($obraId);
        \App\Support\OperationalContext::flashChange($previousContext);

        return $this->dashboard($request, 'Filial alterada.');
    }

    private function dashboard(Request $request, string $message)
    {
        session()->forget('url.intended');
        if ($request->header('X-Inertia')) return \Inertia\Inertia::location(route('dashboard'));
        return redirect()->route('dashboard')->with('success', $message);
    }
}
