<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Erros\RegistroErros;
use App\Services\Saude\PainelSaude;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Erros de todas as empresas: só o Administrador Master, com a permissão do módulo. */
class ErroController extends Controller
{
    public function index(Request $request): Response
    {
        $this->soMaster($request);
        $filtros = $request->validate([
            'situacao' => ['nullable', Rule::in(['aberto', 'resolvido', 'todos'])],
            'origem'   => ['nullable', Rule::in(RegistroErros::ORIGENS)],
            'empresa'  => ['nullable', 'integer'],
            'busca'    => ['nullable', 'string', 'max:100'],
        ]);
        $situacao = $filtros['situacao'] ?? 'aberto';
        $busca = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filtros['busca'] ?? '').'%';

        $erros = DB::table('sistema_erros')
            ->when($situacao !== 'todos', fn ($q) => $q->where('situacao', $situacao))
            ->when($filtros['origem'] ?? null, fn ($q, $origem) => $q->where('origem', $origem))
            ->when($filtros['empresa'] ?? null, fn ($q, $empresa) => $q->whereExists(fn ($s) => $s->selectRaw('1')
                ->from('sistema_erro_ocorrencias')->whereColumn('erro_id', 'sistema_erros.id')->where('company_id', $empresa)))
            ->when($filtros['busca'] ?? null, fn ($q) => $q->where(function ($s) use ($busca) {
                // O caractere de escape padrão muda entre bancos; aqui ele é explícito.
                foreach (['mensagem', 'tela', 'arquivo', 'tipo'] as $coluna) {
                    $s->orWhereRaw("{$coluna} LIKE ? ESCAPE '!'", [$busca]);
                }
            }))
            ->orderByDesc('ultimo_em')->orderByDesc('id')
            ->paginate(25, ['id', 'origem', 'tipo', 'mensagem', 'tela', 'total', 'situacao', 'primeiro_em', 'ultimo_em', 'reaberto_em'])
            ->withQueryString()
            ->through(fn ($e) => $this->comDatas($e));

        return Inertia::render('Admin/Erros/Index', [
            'erros'    => $erros,
            'filtros'  => ['situacao' => $situacao] + $filtros,
            'empresas' => DB::table('companies')->orderBy('name')->get(['id', 'name']),
            'abertos'  => DB::table('sistema_erros')->where('situacao', 'aberto')->count(),
            'manter_dias' => (int) config('erros.manter_dias'),
        ]);
    }

    public function show(Request $request, int $erro): Response
    {
        $this->soMaster($request);
        $linha = DB::table('sistema_erros')->leftJoin('users', 'users.id', '=', 'resolvido_por')
            ->where('sistema_erros.id', $erro)->first(['sistema_erros.*', 'users.name as resolvido_por_nome']);
        abort_unless($linha !== null, 404);
        unset($linha->assinatura);

        return Inertia::render('Admin/Erros/Show', [
            'erro' => $this->comDatas($linha),
            'ocorrencias' => DB::table('sistema_erro_ocorrencias as o')->leftJoin('companies as c', 'c.id', '=', 'o.company_id')
                ->leftJoin('users as u', 'u.id', '=', 'o.user_id')->where('erro_id', $erro)->orderByDesc('ocorrido_em')->orderByDesc('o.id')
                ->limit((int) config('erros.ocorrencias_por_erro'))
                ->get(['o.id', 'c.name as empresa', 'u.name as usuario', 'o.tela', 'o.metodo', 'o.aparelho', 'o.versao', 'o.sem_rede', 'o.ocorrido_em'])
                ->map(function ($o) {
                    $o->ocorrido_em = PainelSaude::data($o->ocorrido_em);
                    $o->sem_rede = (bool) $o->sem_rede;

                    return $o;
                }),
            'manter_dias' => (int) config('erros.manter_dias'),
        ]);
    }

    public function situacao(Request $request, int $erro): RedirectResponse
    {
        $this->soMaster($request);
        $resolver = $request->validate(['situacao' => ['required', Rule::in(['aberto', 'resolvido'])]])['situacao'] === 'resolvido';
        abort_unless(DB::table('sistema_erros')->where('id', $erro)->exists(), 404);
        DB::table('sistema_erros')->where('id', $erro)->update($resolver
            ? ['situacao' => 'resolvido', 'resolvido_em' => now(), 'resolvido_por' => $request->user()->id]
            : ['situacao' => 'aberto', 'resolvido_em' => null, 'resolvido_por' => null]);

        return back()->with('success', $resolver ? 'Erro marcado como resolvido. Se acontecer de novo, ele reabre sozinho.' : 'Erro reaberto.');
    }

    private function soMaster(Request $request): void
    {
        abort_unless($request->user()->type === 'super_admin', 403);
    }

    private function comDatas(object $erro): object
    {
        foreach (['primeiro_em', 'ultimo_em', 'resolvido_em', 'reaberto_em'] as $campo) {
            if (property_exists($erro, $campo)) {
                $erro->{$campo} = PainelSaude::data($erro->{$campo});
            }
        }

        return $erro;
    }
}
