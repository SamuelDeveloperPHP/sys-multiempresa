<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Saude\PainelSaude;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SaudeController extends Controller
{
    public function index(Request $request, PainelSaude $painel): Response
    {
        abort_unless($request->user()->type === 'super_admin', 403);

        $itens = $painel->verificar();
        $registro = DB::table('sistema_saude')->get()->keyBy('verificacao');

        return Inertia::render('Admin/Saude/Index', [
            'geral'   => PainelSaude::pior($itens),
            'itens'   => array_map(fn ($i) => $i + [
                'desde' => $registro->get($i['id'])?->situacao === $i['situacao'] ? PainelSaude::data($registro->get($i['id'])->desde) : null,
            ], $itens),
            'tarefas' => $painel->tarefas(),
            'verificado_em' => PainelSaude::data(now()),
            'monitor_externo' => (bool) config('saude.token'),
        ]);
    }
}
