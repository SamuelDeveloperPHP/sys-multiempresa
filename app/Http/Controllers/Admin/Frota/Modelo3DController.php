<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\Modelo3DPeca;
use App\Models\Frota\Veiculo;
use App\Services\Frota\BibliotecaModelos3D;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Biblioteca de modelos 3D (GLB) do módulo Defeitos 3D.
 *
 * Cada empresa vê os modelos padrão mais os seus. Só altera e exclui os seus;
 * os nomes das peças de um modelo padrão podem ser trocados, mas a troca vale
 * só para a empresa que fez.
 */
class Modelo3DController extends Controller
{
    public function __construct(private BibliotecaModelos3D $biblioteca) {}

    public function index(Request $request): JsonResponse|InertiaResponse
    {
        $registros = Modelo3D::query()->where('ativo', true)
            // só as peças do próprio modelo; os nomes trocados por empresa não contam de novo
            ->withCount(['pecas' => fn ($q) => $q->where(fn ($w) => $w->whereNull('frota_modelo_3d_pecas.company_id')
                ->orWhereColumn('frota_modelo_3d_pecas.company_id', 'frota_modelos_3d.company_id'))])
            ->orderBy('nome')->get();

        if ($request->wantsJson()) {
            return response()->json(['modelos' => $registros->map(fn (Modelo3D $m) => $this->resumo($m) + ['pecas' => $m->pecas_count])]);
        }

        return Inertia::render('Admin/Frota/Modelos3D/Index', [
            // Nesta tela o arquivo sai pela rota do próprio módulo da biblioteca.
            'modelos'        => $registros->map(fn (Modelo3D $m) => array_merge($this->resumo($m), [
                'pecas' => $m->pecas_count,
                'url'   => route('admin.frota.modelos-3d.arquivo', ['modelo3d' => $m->id, 'v' => substr((string) $m->hash, 0, 12)]),
                'url_chave' => $m->ehProtegido() ? route('admin.frota.modelos-3d.chave', ['modelo3d' => $m->id]) : null,
                'nomes' => $m->nomesDasPecas(),
            ])),
            'veiculos'       => Veiculo::query()->orderBy('prefixo')->get(['id', 'prefixo', 'placa', 'modelo', 'modelo_3d_id'])
                ->map(fn (Veiculo $v) => $v->only(['id', 'prefixo', 'placa', 'modelo', 'modelo_3d_id'])),
            'tamanhoMaximo'  => BibliotecaModelos3D::TAMANHO_MAXIMO,
        ]);
    }

    /** Envia um modelo próprio da empresa. */
    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'nome'      => 'required|string|max:120',
            'descricao' => 'nullable|string|max:2000',
            'arquivo'   => 'required|file|max:'.(BibliotecaModelos3D::TAMANHO_MAXIMO / 1024),
        ]);

        try {
            $modelo = $this->biblioteca->guardar(
                (string) file_get_contents($request->file('arquivo')->getRealPath()),
                $dados['nome'],
                CompanyContext::id(),
                $dados['descricao'] ?? null,
                Auth::user()?->email,
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['arquivo' => $e->getMessage()]);
        }

        return response()->json(['modelo' => $this->resumo($modelo)], 201);
    }

    /** Arquivo do modelo (GLB, ou cifrado se protegido). O filtro da biblioteca garante que outra empresa receba 404. */
    public function arquivo(Modelo3D $modelo3d): StreamedResponse
    {
        abort_unless(Storage::disk(BibliotecaModelos3D::DISCO)->exists($modelo3d->arquivo), 404);

        return Storage::disk(BibliotecaModelos3D::DISCO)->response(
            $modelo3d->arquivo,
            Str::slug($modelo3d->nome).($modelo3d->ehProtegido() ? '.sm3d' : '.glb'),
            [
                'Content-Type'           => $modelo3d->ehProtegido() ? 'application/octet-stream' : 'model/gltf-binary',
                // a URL leva ?v=hash: quando o arquivo muda, a URL muda
                'Cache-Control'          => 'private, max-age=31536000, immutable',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /** Chave que abre o arquivo de um modelo protegido. Nunca fica em cache. */
    public function chave(Modelo3D $modelo3d): JsonResponse
    {
        abort_unless($modelo3d->ehProtegido(), 404);

        return response()->json(['chave' => $modelo3d->chave])->header('Cache-Control', 'private, no-store');
    }

    /** Nomes das peças (padrão, trocados pelos da empresa quando existem). */
    public function pecas(Modelo3D $modelo3d): JsonResponse
    {
        return response()->json(['pecas' => $modelo3d->nomesDasPecas()]);
    }

    /** Dá nomes próprios da empresa às peças. Nunca altera o nome padrão. */
    public function salvarPecas(Request $request, Modelo3D $modelo3d): JsonResponse
    {
        $dados = $request->validate([
            'pecas'              => 'required|array|min:1|max:500',
            'pecas.*.parte_nome' => 'required|string|max:191',
            'pecas.*.rotulo'     => 'required|string|max:191',
            'pecas.*.componente' => 'nullable|string|max:120',
        ]);

        $empresa = CompanyContext::id();
        abort_unless($empresa, 403);
        $existentes = $modelo3d->pecas()->pluck('parte_nome')->all();

        DB::transaction(function () use ($dados, $modelo3d, $empresa, $existentes) {
            foreach ($dados['pecas'] as $p) {
                if (! in_array($p['parte_nome'], $existentes, true)) {
                    throw ValidationException::withMessages(['pecas' => "A peça \"{$p['parte_nome']}\" não existe neste modelo."]);
                }
                Modelo3DPeca::withoutGlobalScopes()->updateOrCreate(
                    ['modelo_3d_id' => $modelo3d->id, 'company_id' => $empresa, 'parte_nome' => $p['parte_nome']],
                    ['rotulo' => $p['rotulo'], 'componente' => $p['componente'] ?? null, 'user_edit' => Auth::user()?->email],
                );
            }
        });

        return response()->json(['pecas' => $modelo3d->nomesDasPecas()]);
    }

    /** Exclui um modelo próprio da empresa. Modelos padrão não podem ser excluídos por empresa. */
    public function destroy(Modelo3D $modelo3d): JsonResponse
    {
        abort_unless($modelo3d->pertenceAEmpresaAtual(), 403, 'Modelos padrão não podem ser excluídos.');

        DB::transaction(function () use ($modelo3d) {
            // Todos os veículos da empresa, de qualquer filial: o filtro da filial ativa
            // deixaria os das outras apontando para um modelo excluído (o app não abre o 3D).
            Veiculo::withoutGlobalScopes()
                ->where('company_id', $modelo3d->company_id)
                ->where('modelo_3d_id', $modelo3d->id)
                ->update(['modelo_3d_id' => null]);
            $modelo3d->update(['ativo' => false, 'user_edit' => Auth::user()?->email]);
            $modelo3d->delete();
        });

        return response()->json(['ok' => true]);
    }

    /** Escolhe qual modelo 3D representa o veículo (ou nenhum). */
    public function vincularVeiculo(Request $request, Veiculo $veiculo): JsonResponse
    {
        $dados = $request->validate(['modelo_3d_id' => 'nullable|integer']);
        $modelo = isset($dados['modelo_3d_id']) ? Modelo3D::query()->where('ativo', true)->find($dados['modelo_3d_id']) : null;
        if (isset($dados['modelo_3d_id']) && ! $modelo) {
            throw ValidationException::withMessages(['modelo_3d_id' => 'Modelo 3D não encontrado.']);
        }

        $veiculo->update(['modelo_3d_id' => $modelo?->id, 'user_edit' => Auth::user()?->email]);

        return response()->json(['veiculo_id' => $veiculo->id, 'modelo' => $modelo ? $this->resumo($modelo) : null]);
    }

    private function resumo(Modelo3D $m): array
    {
        return [
            'id'            => $m->id,
            'nome'          => $m->nome,
            'descricao'     => $m->descricao,
            'padrao'        => $m->ehPadrao(),
            'proprio'       => $m->pertenceAEmpresaAtual(),
            'tamanho_bytes' => $m->tamanho_bytes,
            'url'           => $m->urlArquivo(),
            'url_chave'     => $m->urlChave(),
        ];
    }
}
