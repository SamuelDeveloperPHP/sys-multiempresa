<?php

namespace App\Http\Controllers\Mobile\Api;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\StoreAbastecimentoRequest;
use App\Http\Requests\Mobile\StoreChecklistServicoRequest;
use App\Http\Requests\Mobile\StoreDiarioBordoRequest;
use App\Http\Requests\Mobile\UpdateAbastecimentoRequest;
use App\Http\Requests\Mobile\UpdateChecklistServicoRequest;
use App\Http\Requests\Mobile\UpdateDiarioBordoRequest;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Frota\VeiculoChecklist;
use App\Models\Frota\VeiculoChecklistItem;
use App\Models\Frota\VeiculoChecklistServico;
use App\Models\Frota\VeiculoDiarioBordo;
use App\Models\Frota\VeiculoHorimetro;
use App\Models\Frota\VeiculoLocacao;
use App\Models\Frota\VeiculoPreventivaItem;
use App\Models\Frota\VeiculoPreventivaItemRealizada;
use App\Models\Frota\VeiculoQuilometragem;
use App\Models\Funcionario;
use App\Models\FuncionarioFuncao;
use App\Models\Obra;
use App\Models\User;
use App\Policies\Frota\VeiculoAbastecimentoPolicy;
use App\Policies\Frota\VeiculoChecklistServicoPolicy;
use App\Policies\Frota\VeiculoDiarioBordoPolicy;
use App\Services\Frota\ChecklistExecutionContract;
use App\Services\Frota\ChecklistSubmission;
use App\Services\Frota\CicloAbertoService;
use App\Services\Frota\IndicadoresAbastecimento;
use App\Services\Mobile\ConferenciaDeEdicao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * MobileApiController — endpoints JSON consumidos pelos repositories
 * do frontend mobile (Dexie). Cada endpoint retorna { data: [...] } ou
 * { veiculo, preventivas_itens, servicos_preventiva, medicaoAtual }.
 *
 * Para POST/PUT/DELETE, payload e respostas usam nomes "lógicos"
 * (veiculo_id, data, descricao) traduzidos aqui para as colunas reais.
 */
class MobileApiController extends Controller
{
    /**
     * Defense-in-depth: além do trait Tenantable nos models, aplicamos
     * where('company_id', X) explicitamente. Se o trait falhar/for desligado,
     * ainda garantimos isolamento entre empresas.
     */
    private function companyId(): ?int
    {
        return CompanyContext::current()?->id;
    }

    /**
     * Garante que o veiculoId pertence à empresa atual.
     * Retorna o veículo ou aborta 403.
     */
    private function veiculoDaEmpresa(int $veiculoId): Veiculo
    {
        $companyId = $this->companyId();
        $query = Veiculo::query()->where('id', $veiculoId);
        if ($companyId) {
            $query->where('company_id', $companyId);
        }
        $veiculo = $query->first();
        abort_if(! $veiculo, 403, 'Veículo não encontrado ou não pertence à sua empresa.');

        return $veiculo;
    }

    /**
     * Registro travado até o fim da transação: duas edições ao mesmo tempo são
     * conferidas uma depois da outra.
     */
    private function registroParaAlterar(string $modelClass, $id): Model
    {
        $rec = $modelClass::query()->lockForUpdate()->find($id);
        abort_if(! $rec, 404, 'Este registro foi excluído do sistema depois que você o baixou.');

        return $rec;
    }

    /**
     * Confere a edição com o que mudou no servidor desde que o app baixou o registro.
     * Devolve os dados a gravar e os campos que o motorista mudou (null sem `_base`).
     *
     * @return array{0: array, 1: ?array}
     */
    private function conferirEdicao(Request $request, string $tipo, Model $rec, array $atual, array $dados): array
    {
        $base = $request->input('_base');
        if (! is_array($base)) {
            return [$dados, null];
        }
        $resultado = ConferenciaDeEdicao::edicao($tipo, $dados, $atual, $base);
        $this->recusarSeHouverConflito($resultado['conflitos'], $rec, $atual, 'alteração');

        return [$resultado['dados'], $resultado['mudados']];
    }

    private function conferirExclusao(Request $request, string $tipo, Model $rec, array $atual): void
    {
        $base = $request->input('_base');
        if (is_array($base)) {
            $this->recusarSeHouverConflito(ConferenciaDeEdicao::exclusao($tipo, $atual, $base), $rec, $atual, 'exclusão');
        }
    }

    private function recusarSeHouverConflito(array $campos, Model $rec, array $atual, string $acao): void
    {
        if ($campos === []) {
            return;
        }
        $email = $rec->user_edit;
        throw new HttpResponseException(response()->json([
            'code' => 'conflito',
            'message' => "Este registro mudou no sistema antes de a sua {$acao} chegar.",
            'data' => [
                'campos' => $campos,
                'registro' => $atual,
                'alterado_por' => $email ? User::query()->where('email', $email)->value('name') : null,
                'por_voce' => $email !== null && $email === Auth::user()?->email,
                'alterado_em' => $rec->updated_at?->toIso8601String(),
            ],
        ], 409));
    }

    /** A decisão do motorista fica na auditoria, além do antes e depois que toda alteração já grava. */
    private function auditarConflitoResolvido(Request $request, string $modulo, Model $rec): void
    {
        if ($request->boolean('_resolvido')) {
            log_activity('conflito_sincronizacao_resolvido', [
                'module' => $modulo,
                'description' => 'O motorista decidiu um conflito entre o app e o sistema.',
            ], $rec);
        }
    }

    /**
     * Gestores podem atuar em registro alheio somente pela policy. A exceção
     * é registrada depois da mutação, com os valores anterior e resultante.
     */
    private function auditMobileOwnershipOverride(
        bool $isOverride,
        string $action,
        string $module,
        Model $record,
        array $before,
        array $after,
    ): void {
        if (! $isOverride) {
            return;
        }

        log_activity("mobile_ownership_override_{$action}", [
            'module' => $module,
            'model_type' => $record::class,
            'model_id' => $record->getKey(),
            'description' => 'Exceção gerencial em registro mobile de outro usuário.',
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * Idempotência do sync offline: se o cliente reenviar um create com o
     * mesmo client_uuid (retry após resposta perdida), devolvemos o registro
     * já criado em vez de gerar duplicata.
     */
    private function findByClientUuid(string $modelClass, ?string $uuid)
    {
        if (! $uuid) {
            return null;
        }
        $query = $modelClass::query()->where('client_uuid', $uuid);
        if ($companyId = $this->companyId()) {
            $query->where('company_id', $companyId);
        }

        $existing = $query->first();
        if ($existing) {
            abort_unless(Gate::allows('view', $existing), 404);
        }

        return $existing;
    }

    /**
     * Create com proteção contra corrida de retries simultâneos: se o índice
     * unique de client_uuid barrar a duplicata, devolve o registro existente.
     * Retorna [Model $rec, bool $jaExistia].
     */
    private function createComClientUuid(string $modelClass, array $payload): array
    {
        try {
            return [$modelClass::create($payload), false];
        } catch (QueryException $e) {
            $existing = $this->findByClientUuid($modelClass, $payload['client_uuid'] ?? null);
            if ($existing) {
                return [$existing, true];
            }
            throw $e;
        }
    }

    /**
     * Guarda a foto no diretório privado da empresa selecionada.
     * Retorna ['nome', 'path', 'url'] ou null se o data URL for inválido.
     * Entradas já validadas pelo FormRequest (formato data:image + tamanho).
     */
    private function salvarFotoBase64(?string $dataUrl, string $contexto): ?array
    {
        if (!$dataUrl) {
            return null;
        }
        return app(\App\Services\Frota\EvidenciaMobile::class)->guardar($dataUrl, $contexto);
    }

    /**
     * Extrai as fotos base64 (foto_data_url) das respostas de checklist e as
     * salva como arquivo. No JSON persistido fica apenas 'foto_path' — sem
     * isso, cada execução inflaria a coluna `respostas` com megabytes de
     * base64 (estourando post_max_size / max_allowed_packet e inchando o banco).
     * 'foto_path' pré-existente (edição de registro já sincronizado) passa
     * intacto; base64 inválido é descartado sem derrubar o request.
     */
    private function extrairFotosRespostas(?array $respostas, array $anteriores = []): ?array
    {
        if (! $respostas) {
            return $respostas;
        }
        $anteriores = collect($anteriores)->keyBy('item_id');
        foreach ($respostas as $i => $r) {
            $anterior = $anteriores->get($r['item_id'])['foto_path'] ?? null;
            unset($respostas[$i]['foto_url']);
            if (!empty($r['foto_path']) && $r['foto_path'] !== $anterior) {
                throw \Illuminate\Validation\ValidationException::withMessages(['respostas' => 'A foto deve pertencer ao item desta execução.']);
            }
            $dataUrl = $r['foto_data_url'] ?? null;
            unset($respostas[$i]['foto_data_url']);
            $foto = $this->salvarFotoBase64($dataUrl, 'checklist_servicos');
            if ($foto) {
                $respostas[$i]['foto_path'] = $foto['path'];
            }
        }

        return array_values($respostas);
    }

    // -------------------------------------------------------------------------
    // Ping (health-check usado pelo useOnlineStatus)
    // -------------------------------------------------------------------------
    public function ping()
    {
        return response()->json([
            'ok' => true,
            'ts' => now()->toIso8601String(),
            'user' => Auth::user()?->only('id', 'name'),
        ]);
    }

    // -------------------------------------------------------------------------
    // VEÍCULOS — list + show
    // -------------------------------------------------------------------------
    public function veiculosIndex()
    {
        $companyId = $this->companyId();
        $query = Veiculo::query()
            ->select(['id', 'company_id', 'obra_id', 'prefixo', 'placa', 'marca', 'modelo', 'modelo_3d_id',
                'imagem', 'tipo', 'tipo_km', 'tipo_hr',
                'quilometragem_inicial', 'horimetro_inicial'])
            ->orderBy('prefixo');
        if ($companyId) {
            $query->where('company_id', $companyId);
        }
        $baseQuery = clone $query;
        try {
            $query->addSelect([
                'ultima_quilometragem' => VeiculoQuilometragem::query()
                    ->selectRaw('COALESCE(quilometragem_nova, quilometragem_atual)')
                    ->whereColumn('veiculo_id', 'veiculos.id')
                    ->orderByDesc('data_quilometragem')
                    ->orderByDesc('id')
                    ->limit(1),
                'ultimo_horimetro' => VeiculoHorimetro::query()
                    ->selectRaw('COALESCE(horimetro_novo, horimetro_atual)')
                    ->whereColumn('veiculo_id', 'veiculos.id')
                    ->orderByDesc('data_horimetro')
                    ->orderByDesc('id')
                    ->limit(1),
            ]);
            $veiculos = $query->get();
        } catch (QueryException $e) {
            // Algumas instalações antigas ainda não têm as tabelas de medição.
            $veiculos = $baseQuery->get();
        }

        $veiculos = $veiculos->map(function ($veiculo) {
            $veiculo->quilometragem_atual = $veiculo->ultima_quilometragem
                ?? (float) $veiculo->quilometragem_inicial;
            $veiculo->horimetro_atual = $veiculo->ultimo_horimetro
                ?? (float) $veiculo->horimetro_inicial;
            unset($veiculo->ultima_quilometragem, $veiculo->ultimo_horimetro);

            return $veiculo;
        });

        return response()->json([
            'status' => true,
            'data' => $veiculos,
            'veiculos' => $veiculos,
        ]);
    }

    public function veiculosShow($id)
    {
        $veiculo = $this->veiculoDaEmpresa((int) $id);

        // OBS importante: ambas tabelas usam `id_veiculo` (não `veiculo_id`).
        // Migrations: 2026_05_12_000013_create_frota_preventivas_tables.php +
        // 2026_05_19_140001_create_veiculo_preventivas_itens_table.php
        //
        // Try/catch por bloco: se uma tabela opcional não existir (migration
        // ainda não rodada em produção), o app ainda retorna o veículo com
        // listas vazias em vez de 500.
        $preventivasItens = [];
        try {
            $preventivasItens = VeiculoPreventivaItem::where('id_veiculo', $id)->get();
        } catch (\Throwable $e) {
            \Log::warning('[veiculosShow] preventivas_itens falhou', [
                'veiculo_id' => $id, 'msg' => $e->getMessage(),
            ]);
        }

        $servicosPreventiva = [];
        try {
            $servicosPreventiva = VeiculoPreventivaItemRealizada::where('id_veiculo', $id)
                ->orderBy('id', 'desc')
                ->get();
        } catch (\Throwable $e) {
            \Log::warning('[veiculosShow] servicos_preventiva falhou', [
                'veiculo_id' => $id, 'msg' => $e->getMessage(),
            ]);
        }

        // Calcula medição atual a partir das tabelas de leitura (última)
        $kmAtual = $this->ultimaQuilometragem($id) ?? (float) ($veiculo->quilometragem_inicial ?? 0);
        $hrAtual = $this->ultimoHorimetro($id) ?? (float) ($veiculo->horimetro_inicial ?? 0);

        // Anexa pseudo-fields esperados pelo front
        $veiculo->quilometragem_atual = $kmAtual;
        $veiculo->horimetro_atual = $hrAtual;

        $medicaoAtual = ($veiculo->tipo_hr ?? 0) == 1 ? $hrAtual : $kmAtual;

        return response()->json([
            'status' => true,
            'veiculo' => $veiculo,
            'preventivas_itens' => $preventivasItens,
            'servicos_preventiva' => $servicosPreventiva,
            'medicaoAtual' => $medicaoAtual,
        ]);
    }

    /**
     * Última leitura registrada de horímetro do veículo.
     * Tabela: veiculo_horimetro (horimetro_novo = nova leitura).
     */
    private function ultimoHorimetro($veiculoId): ?float
    {
        try {
            $row = VeiculoHorimetro::where('veiculo_id', $veiculoId)
                ->orderByDesc('data_horimetro')
                ->orderByDesc('id')
                ->first();

            return $row ? (float) ($row->horimetro_novo ?? $row->horimetro_atual ?? 0) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Última leitura registrada de quilometragem do veículo.
     * Tabela: veiculo_quilometragems (quilometragem_nova = nova leitura).
     */
    private function ultimaQuilometragem($veiculoId): ?float
    {
        try {
            $row = VeiculoQuilometragem::where('veiculo_id', $veiculoId)
                ->orderByDesc('data_quilometragem')
                ->orderByDesc('id')
                ->first();

            return $row ? (float) ($row->quilometragem_nova ?? $row->quilometragem_atual ?? 0) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // ABASTECIMENTOS — CRUD
    // -------------------------------------------------------------------------
    public function abastecimentosByVeiculo($veiculoId)
    {
        $this->veiculoDaEmpresa((int) $veiculoId); // garante ownership
        $userEmail = Auth::user()?->email;
        $rows = VeiculoAbastecimento::where('veiculo_id', $veiculoId)
            ->where('user_create', $userEmail)                   // ISOLAMENTO POR USUÁRIO
            ->orderBy('data_abastecimento', 'desc')
            ->get();

        return response()->json(['status' => true, 'data' => $this->mapAbastecimentos($rows)]);
    }

    public function abastecimentosStore(StoreAbastecimentoRequest $request)
    {
        // Garante que o veículo pertence à empresa do usuário (e nos dá o
        // veículo, fonte autoritativa de company_id e da obra da locação atual).
        $veiculo = $this->veiculoDaEmpresa((int) $request->veiculo_id);

        // Idempotência: reenvio do mesmo create devolve o registro existente
        if ($existing = $this->findByClientUuid(VeiculoAbastecimento::class, $request->input('client_uuid'))) {
            return response()->json(['status' => true, 'data' => $this->mapUmAbastecimento($existing), 'deduplicated' => true]);
        }

        $payload = $this->normalizeAbastecimento($request->validated());
        // company_id vem do VEÍCULO, não da sessão: o fluxo mobile é por token e
        // CompanyContext::current() (baseado em sessão) volta null aqui, deixando
        // company_id em branco. O veículo carrega o company_id autoritativo.
        $payload['company_id'] = $veiculo->company_id;
        // id_obra vem da locação ATIVA do veículo (data_fim IS NULL). O veículo é
        // alugado a obras diferentes ao longo do tempo, então veiculos.obra_id não
        // é confiável — a obra corrente é a da locação em aberto.
        $payload['id_obra'] = $veiculo->locacaoAtual?->id_obra;
        // Carimba a recepção no servidor: o registro chegou e está persistido.
        $payload['sync_status'] = 1;
        $payload['data_sincronizacao'] = now();
        if ($uuid = $request->input('client_uuid')) {
            $payload['client_uuid'] = $uuid;
        }
        // Foto do comprovante: base64 vira arquivo (convenção legada:
        // arquivo_app = nome, arquivo_servidor = URL). O campo era ignorado
        // e a foto do comprovante nunca chegava ao servidor.
        $foto = $this->salvarFotoBase64($request->validated()['arquivo_app_data_url'] ?? null, 'abastecimentos');
        if ($foto) {
            $payload['arquivo_app'] = $foto['nome'];
            $payload['arquivo_servidor'] = $foto['url'];
        }
        [$rec, $jaExistia] = $this->createComClientUuid(VeiculoAbastecimento::class, $payload);

        return response()->json(
            ['status' => true, 'data' => $this->mapUmAbastecimento($rec), 'deduplicated' => $jaExistia],
            $jaExistia ? 200 : 201
        );
    }

    public function abastecimentosUpdate(UpdateAbastecimentoRequest $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rec = $this->registroParaAlterar(VeiculoAbastecimento::class, $id);
            $this->veiculoDaEmpresa((int) $rec->veiculo_id);
            $isOverride = ! app(VeiculoAbastecimentoPolicy::class)->isOwner($request->user(), $rec);
            Gate::authorize('update', $rec);
            $before = $rec->toArray();
            [$dados] = $this->conferirEdicao($request, 'abastecimento', $rec, $this->mapUmAbastecimento($rec), $request->validated());
            $payload = $this->normalizeAbastecimento($dados, false);
            // Edição via sync também é uma recepção no servidor: recarimba.
            $payload['sync_status'] = 1;
            $payload['data_sincronizacao'] = now();
            // Troca de foto do comprovante na edição (mesma convenção do store)
            $foto = $this->salvarFotoBase64($dados['arquivo_app_data_url'] ?? null, 'abastecimentos');
            if ($foto) {
                $payload['arquivo_app'] = $foto['nome'];
                $payload['arquivo_servidor'] = $foto['url'];
            }
            $rec->update($payload);
            $rec = $rec->fresh();
            $this->auditMobileOwnershipOverride(
                $isOverride,
                'update',
                'frota.abastecimentos',
                $rec,
                $before,
                $rec->toArray(),
            );
            $this->auditarConflitoResolvido($request, 'frota.abastecimentos', $rec);

            return response()->json(['status' => true, 'data' => $this->mapUmAbastecimento($rec)]);
        });
    }

    public function abastecimentosDestroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rec = $this->registroParaAlterar(VeiculoAbastecimento::class, $id);
            $this->veiculoDaEmpresa((int) $rec->veiculo_id);
            $user = Auth::user();
            $isOverride = ! app(VeiculoAbastecimentoPolicy::class)->isOwner($user, $rec);
            Gate::authorize('delete', $rec);
            $before = $rec->toArray();
            $this->conferirExclusao($request, 'abastecimento', $rec, $this->mapUmAbastecimento($rec));
            $rec->delete();
            $this->auditMobileOwnershipOverride(
                $isOverride,
                'delete',
                'frota.abastecimentos',
                $rec,
                $before,
                $rec->toArray(),
            );
            $this->auditarConflitoResolvido($request, 'frota.abastecimentos', $rec);

            return response()->json(['status' => true]);
        });
    }

    private function normalizeAbastecimento(array $in, bool $create = true): array
    {
        $user = Auth::user();
        $out = [
            'veiculo_id' => $in['veiculo_id'] ?? null,
            'id_obra' => $in['id_obra'] ?? null,
            'data_abastecimento' => $in['data'] ?? $in['data_abastecimento'] ?? null,
            'fornecedor' => $in['fornecedor'] ?? null,
            'combustivel' => $in['combustivel'] ?? null,
            'quantidade' => $in['quantidade'] ?? null,
            'valor_do_litro' => $in['valor_do_litro'] ?? null,
            'valor_total' => $in['valor_total'] ?? null,
            'km_atual' => $in['km_atual'] ?? null,
            'hr_atual' => $in['hr_atual'] ?? null,
        ];
        if ($create) {
            $out['user_create'] = $user?->email;
        } else {
            $out['user_edit'] = $user?->email;
        }

        return array_filter($out, fn ($v) => $v !== null);
    }

    /**
     * Cada abastecimento vai com unidade, leitura anterior e CO₂ já calculados
     * (IndicadoresAbastecimento), para o painel do app somar consumo e pegada
     * de carbono sem rede.
     */
    private function mapAbastecimentos($rows): \Illuminate\Support\Collection
    {
        $rows = collect($rows);
        $extras = app(IndicadoresAbastecimento::class)->porRegistro($rows);

        return $rows->map(fn (VeiculoAbastecimento $r) => $this->mapAbastecimento($r) + ($extras[$r->id] ?? []))->values();
    }

    private function mapUmAbastecimento(VeiculoAbastecimento $r): array
    {
        return $this->mapAbastecimentos([$r])->first();
    }

    private function mapAbastecimento(VeiculoAbastecimento $r): array
    {
        return [
            'id' => $r->id,
            'client_uuid' => $r->client_uuid,
            'veiculo_id' => $r->veiculo_id,
            'data' => optional($r->data_abastecimento)->toIso8601String(),
            'fornecedor' => $r->fornecedor,
            'combustivel' => $r->combustivel,
            'quantidade' => (float) $r->quantidade,
            'valor_do_litro' => (float) $r->valor_do_litro,
            'valor_total' => (float) $r->valor_total,
            'km_atual' => $r->km_atual,
            'hr_atual' => $r->hr_atual,
            'observacao' => null,
            // URL do comprovante salvo no servidor (foto capturada no app)
            'comprovante_url' => $r->arquivo_servidor,
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    // -------------------------------------------------------------------------
    // DIÁRIO DE BORDO — CRUD
    // -------------------------------------------------------------------------
    public function diarioByVeiculo($veiculoId)
    {
        $this->veiculoDaEmpresa((int) $veiculoId);
        $userId = Auth::id();
        $rows = VeiculoDiarioBordo::where('id_veiculo', $veiculoId)
            ->where('id_user', $userId)                       // ISOLAMENTO POR USUÁRIO
            ->orderBy('data_cadastro', 'desc')
            ->get()
            ->map(fn ($r) => $this->mapDiario($r));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function diarioStore(StoreDiarioBordoRequest $request, CicloAbertoService $ciclo)
    {
        $veiculoId = (int) ($request->veiculo_id ?? $request->id_veiculo);
        $this->veiculoDaEmpresa($veiculoId);

        // Idempotência ANTES da regra de ciclo: o replay de um create que já
        // abriu ciclo não pode falhar com 422 — devolve o registro existente.
        if ($existing = $this->findByClientUuid(VeiculoDiarioBordo::class, $request->input('client_uuid'))) {
            return response()->json(['status' => true, 'data' => $this->mapDiario($existing), 'deduplicated' => true]);
        }

        $user = Auth::user();
        // Status do ciclo: explícito (ciclo_status) ou implícito — com horário
        // final o diário já chega encerrado (aberto E fechado offline, ver
        // syncQueue.localUpdate). Sem nenhum dos dois: ABERTO (legado).
        $cicloStatus = $request->filled('ciclo_status')
            ? strtoupper((string) $request->input('ciclo_status'))
            : ($request->filled('horario_final') ? CicloAbertoService::STATUS_FECHADO : CicloAbertoService::STATUS_ABERTO);
        // Abrir diário = abrir ciclo. Valida regra "1 ciclo por motorista"; um
        // diário que já nasce FECHADO não deixa ciclo aberto e não passa por ela.
        if ($ciclo->ehAbertura($cicloStatus)) {
            $ciclo->assertPodeAbrir((int) $user->id, $veiculoId, $user->email);
        }

        $payload = $this->normalizeDiario($request->validated());
        $payload['company_id'] = $this->companyId();
        $payload['ciclo_status'] = $cicloStatus;
        // AUTORITATIVO: o responsável é quem abriu o diário (usuário autenticado).
        // Qualquer 'responsavel' vindo do cliente é ignorado — o app exibe o
        // campo somente-leitura; ajustes são prerrogativa do admin (painel web).
        $payload['responsavel'] = $user?->name;
        if ($uuid = $request->input('client_uuid')) {
            $payload['client_uuid'] = $uuid;
        }
        // Foto da ABERTURA (base64 → arquivo; convenção legada)
        $foto = $this->salvarFotoBase64($request->validated()['arquivo_app_data_url'] ?? null, 'diario_bordo');
        if ($foto) {
            $payload['arquivo_app'] = $foto['nome'];
            $payload['arquivo_servidor'] = $foto['url'];
        }
        // Foto do FECHAMENTO, quando o diário já chega encerrado — coluna própria
        $fotoFech = $this->salvarFotoBase64($request->validated()['arquivo_fechamento_data_url'] ?? null, 'diario_bordo');
        if ($fotoFech) {
            $payload['arquivo_fechamento_app'] = $fotoFech['nome'];
            $payload['arquivo_fechamento_servidor'] = $fotoFech['url'];
        }
        [$rec, $jaExistia] = $this->createComClientUuid(VeiculoDiarioBordo::class, $payload);

        return response()->json(
            ['status' => true, 'data' => $this->mapDiario($rec), 'deduplicated' => $jaExistia],
            $jaExistia ? 200 : 201
        );
    }

    public function diarioUpdate(UpdateDiarioBordoRequest $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rec = $this->registroParaAlterar(VeiculoDiarioBordo::class, $id);
            $this->veiculoDaEmpresa((int) $rec->id_veiculo);
            $isOverride = ! app(VeiculoDiarioBordoPolicy::class)->isOwner($request->user(), $rec);
            Gate::authorize('update', $rec);
            $before = $rec->toArray();
            [$dados, $mudados] = $this->conferirEdicao($request, 'diario', $rec, $this->mapDiario($rec), $request->validated());
            $payload = $this->normalizeDiario($dados, false);

            // Fechamento de ciclo: explícito (ciclo_status) ou implícito (horário/hr/km final).
            // Com `_base`, só fecha se o motorista mexeu nisso: editar o texto de um diário
            // que o painel reabriu não pode fechá-lo de novo.
            $deFechamento = ['ciclo_status', 'horario_final', 'hr_final', 'km_final'];
            $mexeu = $mudados === null ? $deFechamento : array_intersect($deFechamento, $mudados);
            if (collect($mexeu)->contains(fn ($campo) => $campo === 'ciclo_status'
                ? strtoupper((string) ($dados[$campo] ?? '')) === CicloAbertoService::STATUS_FECHADO
                : filled($dados[$campo] ?? null))) {
                $payload['ciclo_status'] = CicloAbertoService::STATUS_FECHADO;
            }

            // Foto do FECHAMENTO — coluna própria para não sobrescrever a da abertura
            $fotoFech = $this->salvarFotoBase64($dados['arquivo_fechamento_data_url'] ?? null, 'diario_bordo');
            if ($fotoFech) {
                $payload['arquivo_fechamento_app'] = $fotoFech['nome'];
                $payload['arquivo_fechamento_servidor'] = $fotoFech['url'];
            }
            // Troca da foto de abertura (edição)
            $fotoAb = $this->salvarFotoBase64($dados['arquivo_app_data_url'] ?? null, 'diario_bordo');
            if ($fotoAb) {
                $payload['arquivo_app'] = $fotoAb['nome'];
                $payload['arquivo_servidor'] = $fotoAb['url'];
            }

            $rec->update($payload);
            $rec = $rec->fresh();
            $this->auditMobileOwnershipOverride(
                $isOverride,
                'update',
                'frota.diario',
                $rec,
                $before,
                $rec->toArray(),
            );
            $this->auditarConflitoResolvido($request, 'frota.diario', $rec);

            return response()->json(['status' => true, 'data' => $this->mapDiario($rec)]);
        });
    }

    public function diarioDestroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rec = $this->registroParaAlterar(VeiculoDiarioBordo::class, $id);
            $this->veiculoDaEmpresa((int) $rec->id_veiculo);
            $user = Auth::user();
            $isOverride = ! app(VeiculoDiarioBordoPolicy::class)->isOwner($user, $rec);
            Gate::authorize('delete', $rec);
            $before = $rec->toArray();
            $this->conferirExclusao($request, 'diario', $rec, $this->mapDiario($rec));
            $rec->delete();
            $this->auditMobileOwnershipOverride(
                $isOverride,
                'delete',
                'frota.diario',
                $rec,
                $before,
                $rec->toArray(),
            );
            $this->auditarConflitoResolvido($request, 'frota.diario', $rec);

            return response()->json(['status' => true]);
        });
    }

    private function normalizeDiario(array $in, bool $create = true): array
    {
        $user = Auth::user();
        $out = [
            'id_veiculo' => $in['veiculo_id'] ?? $in['id_veiculo'] ?? null,
            'id_obra' => $in['id_obra'] ?? null,
            'data_cadastro' => $in['data'] ?? $in['data_cadastro'] ?? null,
            'horario_inicial' => $in['horario_inicial'] ?? null,
            'horario_final' => $in['horario_final'] ?? null,
            'descricao_atividade' => $in['descricao'] ?? $in['descricao_atividade'] ?? null,
            'km_anterior' => $in['km_inicial'] ?? null,
            'km_atual' => $in['km_final'] ?? $in['km_atual'] ?? null,
            'hr_anterior' => $in['hr_inicial'] ?? null,
            'hr_atual' => $in['hr_final'] ?? $in['hr_atual'] ?? null,
            // Campos do encerramento (Close.jsx)
            'horas_trabalhadas_minutos' => $in['horas_trabalhadas_minutos'] ?? null,
            'descricao_encerramento' => $in['observacao_fechamento'] ?? $in['descricao_encerramento'] ?? null,
        ];
        if ($create) {
            $out['user_create'] = $user?->email;
            $out['id_user'] = $user?->id;
        } else {
            $out['user_edit'] = $user?->email;
        }

        return array_filter($out, fn ($v) => $v !== null);
    }

    private function mapDiario(VeiculoDiarioBordo $r): array
    {
        return [
            'id' => $r->id,
            'client_uuid' => $r->client_uuid,
            'veiculo_id' => $r->id_veiculo,
            'user_id' => $r->id_user,
            'ciclo_status' => $r->ciclo_status,
            'data' => optional($r->data_cadastro)->toIso8601String(),
            // Snapshot persistido; registros antigos caem no nome do usuário vinculado
            'responsavel' => $r->responsavel ?: $r->user?->name,
            'descricao' => $r->descricao_atividade,
            'descricao_atividade' => $r->descricao_atividade,
            'horario_inicial' => optional($r->horario_inicial)->toIso8601String(),
            'horario_final' => optional($r->horario_final)->toIso8601String(),
            'horas_trabalhadas_minutos' => $r->horas_trabalhadas_minutos,
            'km_inicial' => $r->km_anterior,
            'km_final' => $r->km_atual,
            'hr_inicial' => $r->hr_anterior,
            'hr_final' => $r->hr_atual,
            'observacao' => $r->descricao_encerramento,
            'observacao_fechamento' => $r->descricao_encerramento,
            // Fotos: abertura e fechamento (colunas separadas)
            'foto_url' => $r->arquivo_servidor,
            'foto_fechamento_url' => $r->arquivo_fechamento_servidor,
            'created_at' => $r->created_at?->toIso8601String(),
        ];
    }

    // -------------------------------------------------------------------------
    // CHECKLISTS — templates + execuções
    // -------------------------------------------------------------------------
    /**
     * Lista templates de checklist do veículo (catálogo + itens).
     * Tabela veiculo_checklist tem id_veiculo (não id_obra) — checklist é
     * configurado POR VEÍCULO no sistema. Coluna do nome: nome_checklist.
     * Itens em veiculo_checklist_itens com id_checklist + nome_servico.
     */
    public function checklistsByVeiculo($veiculoId)
    {
        $this->veiculoDaEmpresa((int) $veiculoId); // ownership

        $checklists = VeiculoChecklist::where('id_veiculo', $veiculoId)
            ->where(function ($q) {
                $q->whereNull('situacao')->orWhere('situacao', 'Ativo')->orWhere('situacao', 'ativo');
            })
            ->get();

        $ids = $checklists->pluck('id');
        $itens = VeiculoChecklistItem::whereIn('id_checklist', $ids)
            ->where(function ($q) {
                $q->whereNull('situacao')->orWhere('situacao', 'Ativo')->orWhere('situacao', 'ativo');
            })
            ->get();

        return response()->json([
            'status' => true,
            'checklists' => $checklists->map(fn ($c) => [
                'id' => $c->id,
                'veiculo_id' => $c->id_veiculo,
                'nome' => $c->nome_checklist ?? "Checklist #{$c->id}",
                'descricao' => $c->descricao ?? null,
                'versao' => (int) ($c->versao ?: 1),
            ]),
            'itens' => $itens->map(fn ($i) => [
                'id' => $i->id,
                'checklist_id' => $i->id_checklist,
                'veiculo_id' => $i->id_veiculo,
                'nome' => $i->nome_servico ?? $i->descricao,
                'descricao' => $i->descricao ?? null,
                'periodo_maq_vei' => $i->periodo_maq_vei ?? null,
                'tipo_itens' => $i->tipo_itens ?? null,
                'obrigatorio' => (bool) $i->obrigatorio,
                'critico' => (bool) $i->critico,
            ]),
        ]);
    }

    /**
     * @deprecated Mantido para compatibilidade com clientes antigos.
     * Use checklistsByVeiculo. Esta versão retorna vazio em vez de 500.
     */
    public function checklistsByObra($obraId)
    {
        return response()->json([
            'status' => true,
            'checklists' => [],
            'itens' => [],
            'deprecated' => 'Use /api/mobile/veiculos/{veiculoId}/checklists',
        ]);
    }

    public function checklistsAll()
    {
        // ESCOPO DE EMPRESA obrigatório: sem ele este endpoint vazava os
        // checklists de TODAS as empresas (multi-tenant). Mesmo filtro de
        // situação usado em checklistsByVeiculo.
        $companyId = $this->companyId();

        $qc = VeiculoChecklist::query()->where(function ($q) {
            $q->whereNull('situacao')->orWhere('situacao', 'Ativo')->orWhere('situacao', 'ativo');
        });
        if ($companyId) {
            $qc->where('company_id', $companyId);
        }
        $checklists = $qc->get();

        $itens = VeiculoChecklistItem::whereIn('id_checklist', $checklists->pluck('id'))
            ->where(function ($q) {
                $q->whereNull('situacao')->orWhere('situacao', 'Ativo')->orWhere('situacao', 'ativo');
            })
            ->get();

        return response()->json([
            'status' => true,
            'checklists' => $checklists,
            'itens' => $itens,
        ]);
    }

    public function checklistServicosByVeiculo($veiculoId)
    {
        $this->veiculoDaEmpresa((int) $veiculoId);
        $userEmail = Auth::user()?->email;
        $rows = VeiculoChecklistServico::where('id_veiculo', $veiculoId)
            ->where('user_create', $userEmail)                  // ISOLAMENTO POR USUÁRIO
            ->with(['checklist', 'user', 'itensRealizados.item'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(fn ($r) => $this->mapChecklistServico($r));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function checklistServicosStore(StoreChecklistServicoRequest $request, ChecklistSubmission $submission)
    {
        $veiculoId = (int) $request->veiculo_id;
        $this->veiculoDaEmpresa($veiculoId);
        $user = Auth::user();

        // Idempotência ANTES de qualquer regra: o replay de um create já
        // efetivado não pode falhar (nem cair no cooldown) — devolve o existente.
        if ($existing = $this->findByClientUuid(VeiculoChecklistServico::class, $request->input('client_uuid'))) {
            return response()->json(['status' => true, 'data' => $this->mapChecklistServico($existing), 'deduplicated' => true]);
        }

        // REGRA (gerência, 2026-07-08): checklist é CADASTRO ÚNICO — sem ciclo
        // de abertura/encerramento. Único impedimento: intervalo mínimo de 1h
        // entre checklists do MESMO usuário no MESMO veículo (anti-duplicação;
        // outro motorista no mesmo veículo não é bloqueado — troca de turno).
        // Compara por data_execucao (hora do PREENCHIMENTO), não pela hora do
        // sync — registros feitos offline sincronizam muito depois.
        $dataExecucao = Carbon::parse($request->input('data'));
        $recente = VeiculoChecklistServico::query()
            ->where('id_veiculo', $veiculoId)
            ->where(function ($q) use ($user) {
                $q->where('id_user', $user->id)->orWhere('user_create', $user->email);
            })
            ->whereBetween('data_execucao', [
                $dataExecucao->copy()->subHour(),
                $dataExecucao->copy()->addHour(),
            ])
            ->orderByDesc('data_execucao')
            ->first(['id', 'data_execucao']);

        if ($recente) {
            $minutosRestantes = max(1, 60 - abs($dataExecucao->diffInMinutes($recente->data_execucao)));

            return response()->json([
                'status' => false,
                'message' => 'Você já registrou um checklist deste veículo há pouco. '
                           ."Aguarde {$minutosRestantes} min para registrar um novo.",
                'errors' => ['cooldown' => ['minutos_restantes' => $minutosRestantes]],
            ], 422);
        }

        $prepared = $submission->prepareForTemplate(
            (int) $request->checklist_id,
            $veiculoId,
            $request->validated()['respostas'],
        );

        // Usa as respostas VALIDADAS (whitelist de chaves) e extrai as fotos
        // base64 para arquivos — o JSON persiste apenas foto_path.
        $respostas = $this->extrairFotosRespostas($prepared['respostas']);

        [$rec, $jaExistia] = $this->createComClientUuid(VeiculoChecklistServico::class, [
            'company_id' => $this->companyId(),
            'client_uuid' => $request->input('client_uuid'),
            'id_veiculo' => $veiculoId,
            'id_checklist' => $request->checklist_id,
            'template_versao' => $prepared['template_versao'],
            'template_snapshot' => $prepared['template_snapshot'],
            'resultado_inspecao' => $prepared['resultado_inspecao'],
            'requer_acao' => $prepared['requer_acao'],
            // Registro nasce concluído (sem ciclo). 'tipo'/'ciclo_status' do
            // payload são aceitos por compatibilidade e ignorados.
            'status_ciclo' => CicloAbertoService::STATUS_FECHADO,
            'data_execucao' => $request->data,
            'responsavel' => $request->responsavel,
            'km_atual' => $request->km_atual,
            'hr_atual' => $request->hr_atual,
            'respostas' => $respostas,
            'observacao_geral' => $request->observacao_geral,
            'user_create' => $user?->email,
            'id_user' => $user?->id,
        ]);

        return response()->json(
            ['status' => true, 'data' => $this->mapChecklistServico($rec), 'deduplicated' => $jaExistia],
            $jaExistia ? 200 : 201
        );
    }

    public function checklistServicosUpdate(
        UpdateChecklistServicoRequest $request,
        $id,
        ChecklistSubmission $submission,
    ) {
        return DB::transaction(function () use ($request, $id, $submission) {
            $rec = $this->registroParaAlterar(VeiculoChecklistServico::class, $id);
            $this->veiculoDaEmpresa((int) $rec->id_veiculo);
            $isOverride = ! app(VeiculoChecklistServicoPolicy::class)->isOwner($request->user(), $rec);
            Gate::authorize('update', $rec);
            $before = $rec->toArray();
            [$dados] = $this->conferirEdicao($request, 'checklist', $rec, $this->mapChecklistServico($rec), $request->validated());

            $payload = Arr::only($dados, [
                'data', 'responsavel', 'km_atual', 'hr_atual', 'observacao_geral',
            ]);
            if (isset($dados['respostas'])) {
                // Validadas + fotos base64 extraídas para arquivo (foto_path).
                $prepared = $submission->prepareForExecution($rec, $dados['respostas']);
                $payload['respostas'] = $this->extrairFotosRespostas($prepared['respostas'], $rec->respostas ?? []);
                $payload['template_versao'] = $prepared['template_versao'];
                $payload['template_snapshot'] = $prepared['template_snapshot'];
                $payload['resultado_inspecao'] = $prepared['resultado_inspecao'];
                $payload['requer_acao'] = $prepared['requer_acao'];
            }
            if (isset($payload['data'])) {
                $payload['data_execucao'] = $payload['data'];
                unset($payload['data']);
            }
            // Checklist não tem mais ciclo — status_ciclo não é alterado em edição.
            $payload['user_edit'] = Auth::user()?->email;
            $rec->update($payload);
            $rec = $rec->fresh();
            $this->auditMobileOwnershipOverride(
                $isOverride,
                'update',
                'frota.checklist-execucoes',
                $rec,
                $before,
                $rec->toArray(),
            );
            $this->auditarConflitoResolvido($request, 'frota.checklist-execucoes', $rec);

            return response()->json(['status' => true, 'data' => $this->mapChecklistServico($rec)]);
        });
    }

    public function checklistServicosDestroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rec = $this->registroParaAlterar(VeiculoChecklistServico::class, $id);
            $this->veiculoDaEmpresa((int) $rec->id_veiculo);
            $user = Auth::user();
            $isOverride = ! app(VeiculoChecklistServicoPolicy::class)->isOwner($user, $rec);
            Gate::authorize('delete', $rec);
            $before = $rec->toArray();
            $this->conferirExclusao($request, 'checklist', $rec, $this->mapChecklistServico($rec));
            $rec->delete();
            $this->auditMobileOwnershipOverride(
                $isOverride,
                'delete',
                'frota.checklist-execucoes',
                $rec,
                $before,
                $rec->toArray(),
            );
            $this->auditarConflitoResolvido($request, 'frota.checklist-execucoes', $rec);

            return response()->json(['status' => true]);
        });
    }

    private function mapChecklistServico(VeiculoChecklistServico $r): array
    {
        return app(ChecklistExecutionContract::class)->toArray($r);
    }

    // -------------------------------------------------------------------------
    // LOCAÇÕES — read-only
    // -------------------------------------------------------------------------
    public function locacoesByVeiculo($veiculoId)
    {
        $this->veiculoDaEmpresa((int) $veiculoId);
        $rows = $this->consultaLocacoes()
            ->where('veiculo_id', (int) $veiculoId)
            ->get();

        return response()->json(['status' => true, 'data' => $this->mapLocacoes($rows)]);
    }

    /**
     * Locação = movimentação do veículo (de onde saiu, para onde foi), a mesma
     * tela "Movimentações" do painel. Vai com o nome das filiais e do condutor
     * para o app mostrar sem rede.
     */
    private function consultaLocacoes()
    {
        return VeiculoLocacao::query()
            ->with([
                'obraOrigem:id,nome_fantasia',
                'obraDestino:id,nome_fantasia',
                'funcionario:id,nome',
                'funcionarioDestino:id,nome',
            ])
            ->orderByDesc('data_inicio')->orderByDesc('id');
    }

    private function mapLocacoes($rows): \Illuminate\Support\Collection
    {
        return collect($rows)->map(fn (VeiculoLocacao $l) => [
            'id'               => $l->id,
            'veiculo_id'       => (int) $l->veiculo_id,
            'data_inicio'      => $l->data_inicio?->toDateString(),
            'data_prevista'    => $l->data_prevista?->toDateString(),
            'data_fim'         => $l->data_fim?->toDateString(),
            'origem_endereco'  => $l->origem_endereco,
            'destino_endereco' => $l->destino_endereco,
            'filial_origem'    => $l->obraOrigem?->nome_fantasia,
            'filial_destino'   => $l->obraDestino?->nome_fantasia,
            'condutor'         => $l->funcionario?->nome,
            'condutor_destino' => $l->funcionarioDestino?->nome,
        ])->values();
    }

    // =========================================================================
    // LISTAS GLOBAIS (cross-veículo) — usadas pelas pages /mobile/{recurso}
    // Cada uma filtra por company_id defensivamente.
    // =========================================================================
    public function abastecimentosAll(Request $request)
    {
        $limit = min((int) $request->get('limit', 100), 500);
        $user = Auth::user();
        $q = VeiculoAbastecimento::query()
            ->where('user_create', $user?->email);              // ISOLAMENTO POR USUÁRIO
        if ($cid = $this->companyId()) {
            $q->where('company_id', $cid);
        }
        $rows = $q->orderBy('data_abastecimento', 'desc')
            ->limit($limit)
            ->get();

        return response()->json(['status' => true, 'data' => $this->mapAbastecimentos($rows)]);
    }

    public function diarioAll(Request $request)
    {
        $limit = min((int) $request->get('limit', 100), 500);
        $userId = Auth::id();
        $q = VeiculoDiarioBordo::query()
            ->where('id_user', $userId);                        // ISOLAMENTO POR USUÁRIO
        if ($cid = $this->companyId()) {
            $q->where('company_id', $cid);
        }
        $rows = $q->orderBy('data_cadastro', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => $this->mapDiario($r));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function checklistServicosAll(Request $request)
    {
        $limit = min((int) $request->get('limit', 100), 500);
        $userEmail = Auth::user()?->email;
        $q = VeiculoChecklistServico::query()
            ->where('user_create', $userEmail)                  // ISOLAMENTO POR USUÁRIO
            ->with(['checklist', 'user', 'itensRealizados.item']);
        if ($cid = $this->companyId()) {
            $q->where('company_id', $cid);
        }
        $rows = $q->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => $this->mapChecklistServico($r));

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function locacoesAll(Request $request)
    {
        $limit = min((int) $request->get('limit', 200), 500);
        $q = $this->consultaLocacoes();
        if ($cid = $this->companyId()) {
            $q->where('company_id', $cid);
        }
        $rows = $q->limit($limit)->get();

        return response()->json(['status' => true, 'data' => $this->mapLocacoes($rows)]);
    }

    // =========================================================================
    // PERFIL DO USUÁRIO — endpoint /api/mobile/users/me
    // Retorna user logado + funcionario + obra + função
    // =========================================================================
    public function me()
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'Não autenticado'], 401);
        }

        // Tenta achar funcionário pelo email do usuário
        $funcionario = null;
        $obra = null;
        $funcao = null;

        try {
            $funcionario = Funcionario::where('email', $user->email)
                ->orWhere(function ($q) use ($user) {
                    if (method_exists($user, 'getKey')) {
                        $q->orWhere('id', $user->id_funcionario ?? null);
                    }
                })
                ->first();

            if ($funcionario) {
                if ($funcionario->id_obra) {
                    $obra = Obra::find($funcionario->id_obra);
                }
                if ($funcionario->id_funcao) {
                    $funcao = FuncionarioFuncao::find($funcionario->id_funcao);
                }
            }
        } catch (\Throwable $e) {
            // Silencia — funcionario relacionado é opcional
        }

        return response()->json([
            'status' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'type' => $user->type ?? null,
                'profile_photo' => $user->profile_photo_url ?? null,
                'two_factor' => ! empty($user->two_factor_confirmed_at),
            ],
            'funcionario' => $funcionario ? [
                'id' => $funcionario->id,
                'matricula' => $funcionario->matricula,
                'nome' => $funcionario->nome,
                'cpf' => $funcionario->cpf,
                'celular' => $funcionario->celular,
                'email' => $funcionario->email,
                'imagem_usuario' => $funcionario->imagem_usuario,
                'situacao' => $funcionario->situacao,
            ] : null,
            'obra' => $obra ? [
                'id' => $obra->id,
                'codigo_obra' => $obra->codigo_obra ?? null,
                'nome' => $obra->nome ?? $obra->descricao ?? null,
            ] : null,
            'funcao' => $funcao ? [
                'id' => $funcao->id,
                'funcao' => $funcao->funcao ?? $funcao->nome ?? null,
            ] : null,
        ]);
    }

    /**
     * PUT /api/mobile/users/change-password
     * Body: { current_password, password, password_confirmation }
     *
     * Validações:
     *  - current_password confere com o hash atual
     *  - nova senha tem 8+ chars, letras+números, não pwned (HIBP via Laravel Password rule)
     *  - password_confirmation === password
     */
    public function changePassword(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'Não autenticado'], 401);
        }

        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [
                'required',
                'confirmed',
                Password::min(8)->letters()->numbers()->uncompromised(),
            ],
        ]);

        $user->password = Hash::make($request->password);
        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'Senha alterada com sucesso. Você será desconectado.',
        ]);
    }
}
