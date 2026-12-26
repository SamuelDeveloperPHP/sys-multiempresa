<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\Defeito;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoManutencao;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Defeitos apontados no modelo 3D do veículo. Tudo passa pelo filtro da empresa
 * (Tenantable) e da filial (config/operational_context.php, pelo veículo).
 */
class Defeito3DController extends Controller
{
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        $filtros = $request->validate([
            'status'     => ['nullable', Rule::in(Defeito::STATUS)],
            'veiculo_id' => 'nullable|integer',
            'q'          => 'nullable|string|max:100',
            'nao_lidos'  => 'nullable|boolean',     // vindo do sino de avisos
            'abrir'      => 'nullable|integer',     // defeito que abre selecionado
        ]);

        $consulta = Defeito::query()
            ->with(['veiculo:id,prefixo,placa,modelo,modelo_3d_id', 'usuario:id,name'])
            ->when($filtros['nao_lidos'] ?? false, fn ($q) => $q->where('lido', false))
            ->when($filtros['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filtros['veiculo_id'] ?? null, fn ($q, $v) => $q->where('veiculo_id', $v))
            ->when($filtros['q'] ?? null, fn (Builder $q, $termo) => $q->where(fn (Builder $w) => $w
                ->where('descricao', 'like', "%{$termo}%")
                ->orWhere('tipo', 'like', "%{$termo}%")
                ->orWhereHas('veiculo', fn (Builder $v) => $v->where('prefixo', 'like', "%{$termo}%")->orWhere('placa', 'like', "%{$termo}%"))))
            ->latest('id');

        if ($request->wantsJson()) {
            return response()->json(['defeitos' => $consulta->limit(200)->get()]);
        }

        $pagina = $consulta->paginate(25)->withQueryString();
        $modelos = $this->modelosDosDefeitos($pagina->getCollection());
        $pagina->getCollection()->transform(fn (Defeito $d) => $this->linha($d, $modelos));

        return Inertia::render('Admin/Frota/Defeitos3D/Index', [
            'defeitos'  => $pagina,
            'filtros'   => $filtros,
            'contagem'  => Defeito::query()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'naoLidos'  => Defeito::query()->where('lido', false)->count(),
            'veiculos'  => Veiculo::query()->orderBy('prefixo')->get(['id', 'prefixo', 'placa', 'modelo', 'modelo_3d_id'])
                ->map(fn (Veiculo $v) => [
                    'id' => $v->id, 'prefixo' => $v->prefixo, 'placa' => $v->placa, 'modelo' => $v->modelo,
                    'modelo_3d_id' => $v->modelo_3d_id,
                ]),
            'modelos'   => Modelo3D::query()->where('ativo', true)->orderBy('nome')->get()
                ->map(fn (Modelo3D $m) => ['id' => $m->id, 'nome' => $m->nome, 'url' => $m->urlArquivo(), 'url_chave' => $m->urlChave()]),
            'tipos'     => ['Amassado', 'Trinca', 'Quebrado', 'Vazamento', 'Desgaste', 'Ruído', 'Elétrico', 'Folga', 'Outro'],
        ]);
    }

    public function show(Defeito $defeito): JsonResponse
    {
        return response()->json([
            'defeito' => $defeito->load(['veiculo:id,prefixo,placa,modelo,modelo_3d_id', 'usuario:id,name', 'modelo3d:id,nome,hash']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'veiculo_id'     => 'required|integer',
            'tipo'           => 'required|string|max:80',
            'descricao'      => 'required|string|max:5000',
            'parte_nome'     => 'nullable|string|max:191',
            'componente'     => 'nullable|string|max:120',
            'ponto_modelo'   => 'nullable|array|size:3',
            'ponto_modelo.*' => 'numeric',
            'ponto_local'    => 'nullable|array|size:3',
            'ponto_local.*'  => 'numeric',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'precisao_m'     => 'nullable|numeric|min:0',
            'geo_erro'       => 'nullable|string|max:191',
            'registrado_em'  => 'nullable|date',
            'client_uuid'    => 'nullable|uuid',
        ]);

        // O filtro da empresa e da filial faz um veículo de fora dar 404.
        $veiculo = Veiculo::query()->findOrFail($dados['veiculo_id']);

        // Reenvio da fila offline do celular: devolve o que o MESMO usuário já gravou.
        // O mesmo envio gravado por outro usuário ou em outra filial não é devolvido
        // (mesma regra do app de campo, Mobile\Defeito3DController).
        if (! empty($dados['client_uuid'])) {
            $existente = Defeito::withTrashed()
                ->where('client_uuid', $dados['client_uuid'])
                ->where('user_id', Auth::id())
                ->first();
            if ($existente) {
                return response()->json(['defeito' => $existente], 200);
            }
            $usado = Defeito::withoutGlobalScopes()->withTrashed()
                ->where('company_id', CompanyContext::id())
                ->where('client_uuid', $dados['client_uuid'])
                ->exists();
            abort_if($usado, 409, 'Este envio já foi registrado por outro usuário ou em outra filial.');
        }

        $defeito = Defeito::create($dados + [
            'obra_id'       => $veiculo->obra_id,
            'modelo_3d_id'  => $veiculo->modelo_3d_id,
            'user_id'       => Auth::id(),
            'status'        => Defeito::STATUS_ABERTO,
            'registrado_em' => now(),
            'user_create'   => Auth::user()?->email,
        ]);

        return response()->json(['defeito' => $defeito], 201);
    }

    public function update(Request $request, Defeito $defeito): JsonResponse
    {
        $dados = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(Defeito::STATUS)],
            'lido'   => 'sometimes|boolean',
        ]);

        $defeito->update($dados + ['user_edit' => Auth::user()?->email]);

        return response()->json(['defeito' => $defeito->fresh()]);
    }

    /**
     * Abre uma manutenção corretiva no veículo a partir do defeito (uma vez só) e
     * passa o defeito para "em andamento". A OS segue pela aba Manutenções do veículo.
     */
    public function gerarManutencao(Defeito $defeito): RedirectResponse
    {
        if ($defeito->manutencao_id) {
            return back()->with('error', 'Este defeito já tem uma manutenção.');
        }
        if (in_array($defeito->status, [Defeito::STATUS_RESOLVIDO, Defeito::STATUS_CANCELADO], true)) {
            return back()->with('error', 'Defeito resolvido ou cancelado não gera manutenção.');
        }

        $veiculo = Veiculo::query()->findOrFail($defeito->veiculo_id);
        $peca = $defeito->parte_nome ? $this->rotuloDaPeca($defeito) : null;

        // Dois cliques (ou duas abas) ao mesmo tempo: as duas requisições passam pelas
        // conferências acima antes de qualquer uma gravar. Por isso o defeito é travado
        // e conferido de novo aqui dentro; a segunda espera a primeira e desiste.
        $erro = DB::transaction(function () use ($defeito, $veiculo, $peca) {
            $defeito = Defeito::query()->lockForUpdate()->findOrFail($defeito->id);
            if ($defeito->manutencao_id) {
                return 'Este defeito já tem uma manutenção.';
            }
            if (in_array($defeito->status, [Defeito::STATUS_RESOLVIDO, Defeito::STATUS_CANCELADO], true)) {
                return 'Defeito resolvido ou cancelado não gera manutenção.';
            }

            $manutencao = VeiculoManutencao::create([
                'veiculo_id'       => $veiculo->id,
                'id_obra'          => $veiculo->obra_id,
                'tipo'             => 'Corretiva',
                'situacao'         => 1, // Pendente
                'data_de_execucao' => now()->toDateString(),
                'descricao'        => trim(implode("\n", array_filter([
                    "Defeito 3D #{$defeito->id}: {$defeito->tipo}".($peca ? " em {$peca}" : ''),
                    $defeito->descricao,
                ]))),
                'user_create'      => Auth::user()?->email,
            ]);

            $defeito->update([
                'manutencao_id' => $manutencao->id,
                'status'        => Defeito::STATUS_EM_ANDAMENTO,
                'lido'          => true,
                'user_edit'     => Auth::user()?->email,
            ]);

            return null;
        });

        if ($erro) {
            return back()->with('error', $erro);
        }

        return back()->with('success', 'Manutenção corretiva aberta no veículo '.$veiculo->prefixo.'.');
    }

    // ---------------------------------------------------------------------

    /** @return array<int, Modelo3D> modelos (com o nome das peças) usados nos defeitos da página */
    private function modelosDosDefeitos($defeitos): array
    {
        $ids = $defeitos->map(fn (Defeito $d) => $d->modelo_3d_id ?? $d->veiculo?->modelo_3d_id)->filter()->unique();

        return Modelo3D::query()->whereIn('id', $ids)->get()
            ->each(fn (Modelo3D $m) => $m->setAttribute('nomes', $m->nomesDasPecas()))
            ->keyBy('id')->all();
    }

    private function linha(Defeito $d, array $modelos): array
    {
        // O ponto foi marcado no modelo da época do registro; sem ele, usa o atual do veículo.
        $modelo = $modelos[$d->modelo_3d_id ?? $d->veiculo?->modelo_3d_id] ?? null;
        $peca = $modelo && $d->parte_nome ? ($modelo->nomes[$d->parte_nome] ?? null) : null;

        return [
            'id'            => $d->id,
            'tipo'          => $d->tipo,
            'descricao'     => $d->descricao,
            'status'        => $d->status,
            'lido'          => $d->lido,
            'parte_nome'    => $d->parte_nome,
            'peca'          => $peca['rotulo'] ?? ($d->parte_nome ? str_replace('_', ' ', $d->parte_nome) : null),
            'componente'    => $d->componente ?? $peca['componente'] ?? null,
            'ponto_modelo'  => $d->ponto_modelo,
            'ponto_local'   => $d->ponto_local,
            'registrado_em' => ($d->registrado_em ?? $d->created_at)?->toIso8601String(),
            'usuario'       => $d->usuario?->name,
            'manutencao_id' => $d->manutencao_id,
            'veiculo'       => $d->veiculo ? [
                'id' => $d->veiculo->id, 'prefixo' => $d->veiculo->prefixo, 'placa' => $d->veiculo->placa, 'modelo' => $d->veiculo->modelo,
            ] : null,
            'modelo_3d'     => $modelo ? ['id' => $modelo->id, 'nome' => $modelo->nome, 'url' => $modelo->urlArquivo(), 'url_chave' => $modelo->urlChave()] : null,
        ];
    }

    private function rotuloDaPeca(Defeito $defeito): string
    {
        $modelo = Modelo3D::query()->find($defeito->modelo_3d_id);

        return $modelo?->nomesDasPecas()[$defeito->parte_nome]['rotulo'] ?? str_replace('_', ' ', $defeito->parte_nome);
    }
}
