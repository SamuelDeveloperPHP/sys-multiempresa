<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoEnvio;
use App\Models\Frota\DefeitoEvento;
use App\Models\Frota\DefeitoFoto;
use App\Models\Frota\DefeitoPolitica;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoManutencao;
use App\Services\Frota\Defeitos\AvisosPrazo;
use App\Services\Frota\Defeitos\FotosDefeito;
use App\Services\Frota\Defeitos\TratamentoDefeitos;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'gravidade'  => ['nullable', Rule::in(Defeito::GRAVIDADES)],
            'responsavel' => 'nullable|string|max:20',  // id, "eu" ou "ninguem"
            'vencidos'   => 'nullable|boolean',
            'ordem'      => 'nullable|in:recentes',     // padrão: o que vence primeiro
            'nao_lidos'  => 'nullable|boolean',     // vindo do sino de avisos
            'abrir'      => 'nullable|integer',     // defeito que abre selecionado
        ]);

        $consulta = Defeito::query()
            ->with(['veiculo:id,prefixo,placa,modelo,modelo_3d_id', 'usuario:id,name', 'responsavel:id,name', 'fotos'])
            ->when($filtros['gravidade'] ?? null, fn ($q, $g) => $q->where('gravidade', $g))
            ->when($filtros['vencidos'] ?? false, fn ($q) => $this->vencidos($q))
            ->when($filtros['responsavel'] ?? null, fn ($q, $r) => match ($r) {
                'eu' => $q->where('responsavel_id', Auth::id()),
                'ninguem' => $q->whereNull('responsavel_id'),
                default => $q->where('responsavel_id', (int) $r),
            })
            ->when($filtros['nao_lidos'] ?? false, fn ($q) => $q->where('lido', false))
            ->when($filtros['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filtros['veiculo_id'] ?? null, fn ($q, $v) => $q->where('veiculo_id', $v))
            ->when($filtros['q'] ?? null, fn (Builder $q, $termo) => $q->where(fn (Builder $w) => $w
                ->where('descricao', 'like', "%{$termo}%")
                ->orWhere('tipo', 'like', "%{$termo}%")
                ->orWhereHas('veiculo', fn (Builder $v) => $v->where('prefixo', 'like', "%{$termo}%")->orWhere('placa', 'like', "%{$termo}%"))))
            ->when(($filtros['ordem'] ?? null) !== 'recentes', fn ($q) => $q
                ->orderByRaw("CASE WHEN status IN ('aberto', 'em_andamento') THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN status IN ('aberto', 'em_andamento') THEN COALESCE(prazo_em, '9999-12-31') END"))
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
            // O defeito pedido pelo link pode estar em outra página da lista.
            'pedido'    => ($pedido = isset($filtros['abrir']) ? Defeito::query()->find($filtros['abrir']) : null)
                ? $this->linha($pedido, $this->modelosDosDefeitos(collect([$pedido]))) : null,
            'contagem'  => Defeito::query()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'naoLidos'  => Defeito::query()->where('lido', false)->count(),
            'vencidos'  => $this->vencidos(Defeito::query())->count(),
            'prazos'    => DefeitoPolitica::daEmpresa(CompanyContext::id()),
            'avisos'    => fn () => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.defeitos-3d', 'edit') ? $this->avisos() : null,
            'responsaveis' => app(TratamentoDefeitos::class)->responsaveis(CompanyContext::id()),
            'pode'      => [
                'registrar' => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.defeitos-3d', 'create'),
                'tratar'    => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.defeitos-3d', 'edit'),
                'remover'   => $request->user()->hasModulePermission(CompanyContext::id(), 'frota.defeitos-3d', 'delete'),
            ],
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
            'linha'   => $this->linha($defeito, $this->modelosDosDefeitos(collect([$defeito]))),
            'defeito' => $defeito->load(['veiculo:id,prefixo,placa,modelo,modelo_3d_id', 'usuario:id,name', 'modelo3d:id,nome,hash']),
            'eventos' => DefeitoEvento::query()->where('defeito_id', $defeito->id)->orderByDesc('id')->get()->map(fn (DefeitoEvento $e) => [
                'id' => $e->id, 'tipo' => $e->tipo, 'de' => $e->de, 'para' => $e->para, 'texto' => $e->texto, 'ator' => $e->ator, 'quando' => $e->created_at?->toIso8601String(),
            ]),
            // Para juntar vários defeitos do veículo na mesma manutenção.
            'manutencoes' => $defeito->manutencao_id || ! $defeito->emAberto() ? [] : VeiculoManutencao::query()
                ->where('veiculo_id', $defeito->veiculo_id)->whereIn('situacao', [1, 2])->latest('id')->limit(20)->get(['id', 'tipo', 'descricao', 'data_de_execucao'])
                ->map(fn (VeiculoManutencao $m) => ['id' => $m->id, 'nome' => "#{$m->id} · ".($m->tipo ?: 'Manutenção').' · '.str((string) $m->descricao)->squish()->limit(60)]),
        ]);
    }

    /** Prazo de cada gravidade na empresa. Vale para os próximos defeitos e para quem mudar de gravidade. */
    public function prazos(Request $request): RedirectResponse
    {
        $horas = $request->validate(collect(Defeito::GRAVIDADES)->mapWithKeys(fn ($g) => ["horas_{$g}" => 'required|integer|min:1|max:8760'])->all());
        $avisos = $request->validate(['avisar' => 'sometimes|boolean', 'emails' => 'sometimes|array|max:20', 'emails.*' => 'email|max:191'], ['emails.*.email' => 'Há um endereço de e-mail inválido na lista.']);
        if (isset($avisos['emails'])) {
            $avisos['emails'] = array_values(array_unique($avisos['emails']));
        }
        for ($i = 1; $i < count(Defeito::GRAVIDADES); $i++) {
            if ($horas['horas_'.Defeito::GRAVIDADES[$i]] < $horas['horas_'.Defeito::GRAVIDADES[$i - 1]]) {
                return back()->withErrors(['prazos' => 'O prazo de um defeito menos grave não pode ser menor que o de um mais grave.']);
            }
        }
        DefeitoPolitica::updateOrCreate(['company_id' => CompanyContext::id()], $horas + $avisos + ['user_edit' => Auth::user()?->email]);

        return back()->with('success', 'Prazos e avisos salvos. Os prazos valem para os próximos defeitos.');
    }

    public function testarAviso(AvisosPrazo $avisos): RedirectResponse
    {
        $envio = $avisos->testar(CompanyContext::current());

        return $envio->situacao === 'enviado'
            ? back()->with('success', 'E-mail de teste enviado para '.implode(', ', $envio->destinatarios).'.')
            : back()->with('error', $envio->erro);
    }

    private function avisos(): array
    {
        $politica = DefeitoPolitica::avisosDaEmpresa(CompanyContext::id());
        $nomes = fn ($ids) => \App\Models\User::whereKey($ids)->pluck('name', 'id');
        $envios = DefeitoEnvio::query()->latest('id')->limit(5)->get();
        $pessoas = $nomes($envios->pluck('user_id')->filter());

        return $politica + [
            'padrao' => $politica['emails'] ? [] : app(AvisosPrazo::class)->destinatarios(CompanyContext::current()),
            'envios' => $envios->map(fn (DefeitoEnvio $e) => [
                'id' => $e->id, 'motivo' => $e->motivo, 'situacao' => $e->situacao, 'erro' => $e->erro, 'defeitos' => count($e->defeitos), 'tentativas' => $e->tentativas,
                'para' => $e->user_id ? ($pessoas[$e->user_id] ?? 'Responsável') : implode(', ', $e->destinatarios), 'quando' => $e->ultima_tentativa_em?->toIso8601String(),
            ]),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'veiculo_id'     => 'required|integer',
            'tipo'           => 'required|string|max:80',
            'descricao'      => 'required|string|max:5000',
            'gravidade'      => ['nullable', Rule::in(Defeito::GRAVIDADES)],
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

    public function update(Request $request, Defeito $defeito, TratamentoDefeitos $tratamento): JsonResponse
    {
        $dados = $request->validate([
            'status'         => ['sometimes', 'required', Rule::in(Defeito::STATUS)],
            'texto'          => 'nullable|string|max:2000', // o que foi feito, ou o motivo da mudança
            'gravidade'      => ['sometimes', 'required', Rule::in(Defeito::GRAVIDADES)],
            'prazo_em'       => 'sometimes|nullable|date',  // vazio volta ao prazo da gravidade
            'responsavel_id' => 'sometimes|nullable|integer',
            'lido'           => 'sometimes|boolean',
        ]);

        try {
            $tratamento->alterar($defeito, $dados);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['defeito' => $defeito->fresh()]);
    }

    public function comentar(Request $request, Defeito $defeito, TratamentoDefeitos $tratamento): JsonResponse
    {
        $tratamento->comentar($defeito, $request->validate(['texto' => 'required|string|max:2000'])['texto']);

        return response()->json(['ok' => true], 201);
    }

    /** Tudo o que já foi apontado no veículo, para marcar no modelo 3D atual dele. */
    public function doVeiculo(Request $request, Veiculo $veiculo): JsonResponse
    {
        $defeitos = Defeito::query()->with(['veiculo:id,prefixo,placa,modelo,modelo_3d_id', 'usuario:id,name', 'responsavel:id,name', 'fotos'])
            ->where('veiculo_id', $veiculo->id)->latest('id')->limit(300)->get();
        $modelos = $this->modelosDosDefeitos($defeitos);
        $modelo = $veiculo->modelo_3d_id ? Modelo3D::query()->find($veiculo->modelo_3d_id) : null;

        return response()->json([
            'modelo'   => $modelo ? ['id' => $modelo->id, 'nome' => $modelo->nome, 'url' => $modelo->urlArquivo(), 'url_chave' => $modelo->urlChave()] : null,
            'defeitos' => $defeitos->map(fn (Defeito $d) => $this->linha($d, $modelos)),
        ]);
    }

    public function guardarFoto(Request $request, Defeito $defeito, FotosDefeito $fotos, TratamentoDefeitos $tratamento): JsonResponse
    {
        $dados = $request->validate(['foto' => 'required|file|max:3072', 'momento' => 'required|in:defeito,conserto']);
        try {
            $foto = $fotos->guardar($defeito, (string) file_get_contents($dados['foto']->getRealPath()), $dados['momento']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($foto->wasRecentlyCreated) {
            $tratamento->registrarFoto($defeito, $foto->momento);
        }

        return response()->json(['foto' => $foto->paraTela()], $foto->wasRecentlyCreated ? 201 : 200);
    }

    public function foto(Defeito $defeito, DefeitoFoto $foto, FotosDefeito $fotos): StreamedResponse
    {
        abort_unless($foto->defeito_id === $defeito->id, 404);

        return $fotos->servir($foto);
    }

    public function removerFoto(Defeito $defeito, DefeitoFoto $foto, FotosDefeito $fotos, TratamentoDefeitos $tratamento): JsonResponse
    {
        abort_unless($foto->defeito_id === $defeito->id, 404);
        $fotos->remover($defeito, $foto, $tratamento);

        return response()->json(['ok' => true]);
    }

    /** Abre uma manutenção corretiva no veículo a partir do defeito. A OS segue pela aba Manutenções do veículo. */
    public function gerarManutencao(Defeito $defeito): RedirectResponse
    {
        try {
            app(TratamentoDefeitos::class)->abrirManutencao($defeito);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Manutenção corretiva aberta no veículo '.$defeito->veiculo?->prefixo.'.');
    }

    /** Põe o defeito em uma manutenção que já está aberta no mesmo veículo. */
    public function usarManutencao(Request $request, Defeito $defeito, TratamentoDefeitos $tratamento): RedirectResponse
    {
        $id = (int) $request->validate(['manutencao_id' => 'required|integer'])['manutencao_id'];
        try {
            $tratamento->usarManutencao($defeito, $id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Defeito incluído na manutenção #{$id}.");
    }

    // ---------------------------------------------------------------------

    private function vencidos(Builder $q): Builder
    {
        return $q->whereIn('status', [Defeito::STATUS_ABERTO, Defeito::STATUS_EM_ANDAMENTO])->where('prazo_em', '<', now());
    }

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
            'gravidade'     => $d->gravidade,
            'prazo_em'      => $d->prazo_em?->toIso8601String(),
            'prazo_manual'  => $d->prazo_manual,
            'vencido'       => $d->vencido(),
            'responsavel'   => $d->responsavel ? ['id' => $d->responsavel->id, 'nome' => $d->responsavel->name] : null,
            'solucao'       => $d->solucao,
            'encerrado_em'  => $d->encerrado_em?->toIso8601String(),
            'fotos'         => $d->fotos->map(fn (DefeitoFoto $f) => $f->paraTela())->values(),
            'transicoes'    => Defeito::TRANSICOES[$d->status] ?? [],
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
}
