<?php

namespace App\Http\Controllers\Mobile;

use App\Helpers\CompanyContext;
use App\Http\Controllers\Admin\Frota\Modelo3DController;
use App\Http\Controllers\Controller;
use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoFoto;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\Veiculo;
use App\Services\Frota\Defeitos\FotosDefeito;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Defeitos 3D no aplicativo de campo (/mobile): o motorista toca a peça no modelo
 * 3D do veículo e registra o defeito, inclusive sem rede (fila offline).
 *
 * Tudo passa pelo filtro da empresa e da filial: veículo, modelo ou defeito de
 * fora dá 404. O reenvio da fila usa o client_uuid e nunca duplica o defeito.
 */
class Defeito3DController extends Controller
{
    /** Dados do modelo 3D e o nome das peças, para o app guardar e usar sem rede. */
    public function modelo(Modelo3D $modelo3d): JsonResponse
    {
        return response()->json([
            'modelo' => [
                'id'            => $modelo3d->id,
                'nome'          => $modelo3d->nome,
                'hash'          => $modelo3d->hash,
                'tamanho_bytes' => $modelo3d->tamanho_bytes,
                'arquivo'       => '/defeitos-3d/modelos/'.$modelo3d->id.'/arquivo?v='.substr((string) $modelo3d->hash, 0, 12),
                'chave'         => $modelo3d->ehProtegido() ? $modelo3d->chave : null, // abre o arquivo protegido
            ],
            'pecas' => $modelo3d->nomesDasPecas(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Arquivo GLB. Mesma regra do painel: modelo de outra empresa dá 404. */
    public function arquivo(Modelo3D $modelo3d): StreamedResponse
    {
        return app(Modelo3DController::class)->arquivo($modelo3d);
    }

    /** Defeitos do veículo (os mais recentes), com o nome da peça que a empresa usa. */
    public function index(int $veiculoId): JsonResponse
    {
        $veiculo = $this->veiculo($veiculoId);

        $defeitos = Defeito::query()
            ->where('company_id', CompanyContext::id())
            ->where('veiculo_id', $veiculo->id)
            ->with('fotos')
            ->latest('id')
            ->limit(50)
            ->get();

        $nomes = $this->nomesDosModelos($defeitos->pluck('modelo_3d_id')->push($veiculo->modelo_3d_id));

        return response()->json([
            'data' => $defeitos->map(fn (Defeito $d) => $this->linha($d, $nomes))->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'client_uuid'    => 'required|uuid',
            'veiculo_id'     => 'required|integer',
            'modelo_3d_id'   => 'nullable|integer',
            'tipo'           => 'required|string|max:80',
            'descricao'      => 'required|string|max:5000',
            'gravidade'      => 'nullable|in:'.implode(',', Defeito::GRAVIDADES), // o app antigo não manda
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
        ]);

        // Reenvio da fila offline (resposta perdida, envio em segundo plano...):
        // devolve o defeito que já foi gravado.
        if ($existente = $this->doMesmoEnvio($dados['client_uuid'])) {
            return $this->resposta($existente, 200);
        }

        $veiculo = $this->veiculo((int) $dados['veiculo_id']);

        // O ponto foi marcado no modelo que o aparelho tinha; se esse modelo não
        // estiver mais disponível para a empresa, fica o modelo atual do veículo.
        $modelo = isset($dados['modelo_3d_id']) ? Modelo3D::query()->find($dados['modelo_3d_id']) : null;

        $registro = [
            'company_id'    => CompanyContext::id(),
            'obra_id'       => $veiculo->obra_id,
            'veiculo_id'    => $veiculo->id,
            'modelo_3d_id'  => $modelo?->id ?? $veiculo->modelo_3d_id,
            'user_id'       => Auth::id(),
            'client_uuid'   => $dados['client_uuid'],
            'tipo'          => $dados['tipo'],
            'descricao'     => $dados['descricao'],
            'gravidade'     => $dados['gravidade'] ?? 'media',
            'parte_nome'    => $dados['parte_nome'] ?? null,
            'componente'    => $dados['componente'] ?? null,
            'ponto_modelo'  => $dados['ponto_modelo'] ?? null,
            'ponto_local'   => $dados['ponto_local'] ?? null,
            'latitude'      => $dados['latitude'] ?? null,
            'longitude'     => $dados['longitude'] ?? null,
            'precisao_m'    => isset($dados['precisao_m']) ? min((float) $dados['precisao_m'], 999999) : null,
            'geo_erro'      => isset($dados['latitude'], $dados['longitude']) ? null : ($dados['geo_erro'] ?? null),
            'status'        => Defeito::STATUS_ABERTO,
            'lido'          => false,
            'registrado_em' => $this->horaDoAparelho($dados['registrado_em'] ?? null),
            'user_create'   => Auth::user()?->email,
        ];

        try {
            $defeito = Defeito::create($registro);
        } catch (QueryException $e) {
            // Dois envios do mesmo defeito ao mesmo tempo: o índice único barra o segundo.
            if ($existente = $this->doMesmoEnvio($dados['client_uuid'])) {
                return $this->resposta($existente, 200);
            }
            $usado = Defeito::withoutGlobalScopes()->withTrashed()
                ->where('company_id', CompanyContext::id())
                ->where('client_uuid', $dados['client_uuid'])
                ->exists();
            abort_if($usado, 409, 'Este envio já foi registrado por outro usuário ou em outra filial.');
            throw $e;
        }

        return $this->resposta($defeito, 201);
    }

    /**
     * Uma foto por envio: o defeito chega primeiro e nunca espera por elas. O aparelho só conhece
     * o client_uuid do defeito, que pode ainda estar a caminho; nesse caso ele tenta de novo depois.
     */
    public function guardarFoto(Request $request, FotosDefeito $fotos): JsonResponse
    {
        $dados = $request->validate(['client_uuid' => 'required|uuid', 'defeito_uuid' => 'required|uuid', 'foto' => 'required|string|max:4300000']);
        $defeito = $this->doMesmoEnvio($dados['defeito_uuid']);
        if (! $defeito) {
            $foraDoAlcance = Defeito::withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('client_uuid', $dados['defeito_uuid'])->exists();

            return $foraDoAlcance
                ? response()->json(['message' => 'O defeito desta foto está em outra filial ou é de outro usuário.'], 422)
                : response()->json(['message' => 'O defeito desta foto ainda não chegou.'], 503);
        }
        if ($defeito->trashed()) {
            return response()->json(['message' => 'O defeito desta foto foi removido.'], 422);
        }
        try {
            $foto = $fotos->guardar($defeito, (string) base64_decode(Str::after($dados['foto'], ','), true), 'defeito', $dados['client_uuid']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $foto->paraTela(app: true) + ['client_uuid' => $dados['client_uuid'], 'defeito_uuid' => $dados['defeito_uuid']]], $foto->wasRecentlyCreated ? 201 : 200);
    }

    public function foto(DefeitoFoto $foto, FotosDefeito $fotos): StreamedResponse
    {
        return $fotos->servir($foto);
    }

    // ---------------------------------------------------------------------

    /** Veículo da empresa (e da filial ativa). De fora: 404. */
    private function veiculo(int $id): Veiculo
    {
        return Veiculo::query()->where('company_id', CompanyContext::id())->findOrFail($id);
    }

    /** O mesmo envio, do mesmo usuário, já gravado (mesmo que depois excluído). */
    private function doMesmoEnvio(string $uuid): ?Defeito
    {
        return Defeito::withTrashed()
            ->where('company_id', CompanyContext::id())
            ->where('client_uuid', $uuid)
            ->where('user_id', Auth::id())
            ->first();
    }

    /** Hora do aparelho (o registro pode ter sido feito sem rede), no fuso do sistema. */
    private function horaDoAparelho(?string $valor): Carbon
    {
        if (! $valor) {
            return now();
        }
        $hora = Carbon::parse($valor)->setTimezone(config('app.timezone'));

        // Relógio do aparelho adiantado não cria defeito "no futuro".
        return $hora->greaterThan(now()->addMinutes(5)) ? now() : $hora;
    }

    private function resposta(Defeito $defeito, int $status): JsonResponse
    {
        $nomes = $this->nomesDosModelos(collect([$defeito->modelo_3d_id]));

        return response()->json(['data' => $this->linha($defeito, $nomes)], $status)
            ->header('Cache-Control', 'private, no-store');
    }

    /** @return array<int, array<string, array>> nome das peças de cada modelo, pela empresa atual */
    private function nomesDosModelos($ids): array
    {
        $ids = collect($ids)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return Modelo3D::query()->withTrashed()->whereIn('id', $ids)->get()
            ->mapWithKeys(fn (Modelo3D $m) => [$m->id => $m->nomesDasPecas()])
            ->all();
    }

    private function linha(Defeito $d, array $nomes): array
    {
        $meu = (int) $d->user_id === (int) Auth::id();
        $peca = $d->parte_nome ? ($nomes[$d->modelo_3d_id][$d->parte_nome] ?? null) : null;

        return [
            'id'             => $d->id,
            // Só o dono recebe o client_uuid: é o que liga o registro do servidor à cópia do aparelho.
            'client_uuid'    => $meu ? $d->client_uuid : null,
            'veiculo_id'     => (int) $d->veiculo_id,
            'modelo_3d_id'   => $d->modelo_3d_id ? (int) $d->modelo_3d_id : null,
            'tipo'           => $d->tipo,
            'descricao'      => $d->descricao,
            'parte_nome'     => $d->parte_nome,
            'peca'           => $peca['rotulo'] ?? ($d->parte_nome ? str_replace('_', ' ', $d->parte_nome) : null),
            'componente'     => $d->componente ?? ($peca['componente'] ?? null),
            'ponto_modelo'   => $d->ponto_modelo,
            'ponto_local'    => $d->ponto_local,
            'status'         => $d->status,
            'gravidade'      => $d->gravidade,
            'solucao'        => $d->solucao, // o motorista vê o que foi feito
            'encerrado_em'   => $d->encerrado_em?->toIso8601String(),
            'fotos'          => $d->fotos->map(fn (DefeitoFoto $f) => $f->paraTela(app: true))->values(),
            'tem_manutencao' => (bool) $d->manutencao_id,
            'meu'            => $meu,
            'registrado_em'  => ($d->registrado_em ?? $d->created_at)?->toIso8601String(),
        ];
    }
}
