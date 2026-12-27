<?php

namespace App\Services\Frota\Pneus;

use App\Models\Frota\PneuOperacao;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Executa uma alteração de pneus e registra quem, quando, de onde e o que mudou, tudo na mesma transação:
 * ou a alteração e o registro existem, ou nenhum dos dois.
 *
 * Com uma chave, o reenvio da mesma solicitação (tempo esgotado, clique duplo) devolve o resultado original.
 */
class RegistroOperacoes
{
    private const CAMPOS = ['obra_id', 'numero_fogo', 'dot', 'marca', 'modelo', 'medida', 'desenho', 'tipo', 'vida_atual', 'valor_compra', 'data_compra', 'nota_fiscal',
        'fornecedor_id', 'situacao', 'sulco_novo_mm', 'deleted_at'];

    /** @var array<int, array> como cada pneu estava depois de bloqueado e antes de mudar */
    private array $antes = [];

    /** @var array<int, array{antes: array, depois: array}> */
    private array $detalhes = [];

    public function __construct(private readonly AvaliadorPneus $avaliador) {}

    public function executar(string $tipo, int $empresa, callable $acao, array $dados = [], ?string $ator = null, ?string $chave = null, ?int $veiculoId = null, ?string $motivo = null): mixed
    {
        $dados = json_decode((string) json_encode($dados), true); // o mesmo formato que volta do banco, para comparar no reenvio
        if ($feita = $this->jaFeita($empresa, $chave, $tipo, $dados)) {
            return $feita->resultado['retorno'];
        }
        try {
            $retorno = DB::transaction(function () use ($tipo, $empresa, $acao, $dados, $ator, $chave, $veiculoId, $motivo) {
                $this->antes = $this->detalhes = [];
                // Gravar a chave primeiro faz o reenvio simultâneo esperar aqui até a primeira solicitação terminar.
                $operacao = new PneuOperacao(['company_id' => $empresa, 'chave' => $chave, 'tipo' => $tipo, 'origem' => $this->origem(),
                    'user_id' => Auth::id(), 'ator' => $ator, 'motivo' => $motivo, 'dados' => $dados]);
                $operacao->saveQuietly();
                $retorno = $acao();
                if ($tipo === 'mudanca_filial' && ! $this->antes) {
                    $operacao->delete(); // veículo sem pneus: nada a registrar

                    return $retorno;
                }
                foreach ($this->antes as $pneuId => $antes) {
                    $depois = $this->foto($pneuId);
                    $campos = array_filter(array_keys($depois), fn ($c) => ($antes[$c] ?? null) !== $depois[$c]);
                    $operacao->itens()->make([
                        'pneu_id' => $pneuId,
                        'antes'   => array_intersect_key($antes, array_flip($campos)) + ($this->detalhes[$pneuId]['antes'] ?? []),
                        'depois'  => array_intersect_key($depois, array_flip($campos)) + ($this->detalhes[$pneuId]['depois'] ?? []),
                    ])->saveQuietly();
                }
                // O veículo só entra agora, já bloqueado pela ação: antes, a chave estrangeira travaria duas operações no mesmo veículo.
                $operacao->fill(['veiculo_id' => $veiculoId, 'resultado' => ['retorno' => $retorno]])->saveQuietly();

                return $retorno;
            }, 3);
        } catch (QueryException $e) {
            if ($feita = $this->jaFeita($empresa, $chave, $tipo, $dados)) {
                return $feita->resultado['retorno'];
            }
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw new DomainException('Outro usuário alterou este pneu ou posição. Atualize a tela e tente novamente.');
            }
            if ((string) $e->getCode() === '40001' || in_array($e->errorInfo[1] ?? null, [1205, 1213], true)) {
                throw new DomainException('Outra pessoa está alterando este pneu ou veículo agora. Nada foi salvo; tente novamente.');
            }
            throw $e;
        }
        if ($this->antes) {
            $this->avaliador->depoisDe($empresa, array_keys($this->antes));
        }

        return $retorno;
    }

    /** Guarda o estado de um pneu já bloqueado; o que mudar até o fim da transação vai para o registro. */
    public function observar(int $pneuId, bool $novo = false): void
    {
        $this->antes[$pneuId] ??= $novo ? [] : $this->foto($pneuId);
    }

    /** Mudança fora do cadastro do pneu, como a medição de um evento. */
    public function detalhar(int $pneuId, string $campo, mixed $antes, mixed $depois): void
    {
        $this->detalhes[$pneuId]['antes'][$campo] = $antes;
        $this->detalhes[$pneuId]['depois'][$campo] = $depois;
    }

    private function foto(int $pneuId): array
    {
        $vaga = DB::table('pneu_montagens_ativas')->where('pneu_id', $pneuId)->first(['veiculo_id', 'posicao']);

        return (array) DB::table('pneus')->where('id', $pneuId)->first(self::CAMPOS)
            + ['veiculo_id' => $vaga?->veiculo_id, 'posicao' => $vaga?->posicao];
    }

    private function jaFeita(int $empresa, ?string $chave, string $tipo, array $dados): ?PneuOperacao
    {
        $feita = $chave ? PneuOperacao::withoutGlobalScopes()->where('company_id', $empresa)->where('chave', $chave)->first() : null;
        if ($feita && ($feita->tipo !== $tipo || $feita->dados != $dados || ($feita->user_id !== null && $feita->user_id !== Auth::id()))) {
            throw new DomainException('Esta solicitação já foi registrada com outros dados. Atualize a tela antes de tentar de novo.');
        }

        return $feita;
    }

    private function origem(): string
    {
        return match (true) {
            app()->runningInConsole() && ! app()->runningUnitTests() => 'sistema',
            request()->is('mobile/*', 'api/*') => 'app',
            default => 'painel',
        };
    }
}
