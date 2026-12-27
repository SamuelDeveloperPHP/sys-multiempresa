<?php

namespace App\Services\Frota;

use App\Models\Frota\Pneu;
use App\Models\Frota\PneuInspecao;
use App\Models\Frota\PneuMontagemAtiva;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\Veiculo;
use App\Services\Frota\Pneus\RegistroOperacoes;
use App\Services\Frota\Pneus\RegrasPneus;
use DomainException;

/**
 * Alterações de pneus. Todas passam pelo RegistroOperacoes, que cuida da transação, da auditoria e do reenvio.
 * "chave" identifica a solicitação: repetir a mesma não registra de novo.
 */
class PneuOperationService
{
    public function __construct(private readonly RegistroOperacoes $registro) {}

    public function montar(
        Veiculo $veiculo,
        int $pneuId,
        string $posicao,
        string $data,
        ?int $medicao,
        ?string $email,
        ?string $chave = null,
    ): void {
        $this->registro->executar('montagem', $veiculo->company_id, function () use ($veiculo, $pneuId, $posicao, $data, $medicao, $email) {
            $veiculo = $this->bloquearVeiculo($veiculo->id);
            $pneu = $this->bloquearPneu($pneuId);
            $this->mesmaEmpresa($pneu, $veiculo);
            $this->validarPosicao($veiculo, $posicao);

            if ($pneu->situacao !== 'estoque') {
                throw new DomainException('Só é possível montar um pneu que está em estoque.');
            }

            if (PneuMontagemAtiva::query()->where('pneu_id', $pneu->id)->lockForUpdate()->exists()) {
                throw new DomainException('Este pneu já possui uma montagem ativa. Atualize a tela.');
            }

            if ($this->posicaoAtiva($veiculo->id, $posicao, true)) {
                throw new DomainException('A posição já está ocupada. Atualize a tela.');
            }

            [$medicaoAutomatica, $tipo] = $this->medicaoAtual($veiculo);
            $movimento = $this->movimentar($pneu, [
                'tipo' => 'montagem',
                'veiculo_id' => $veiculo->id,
                'posicao' => $posicao,
                'medicao' => $medicao ?? $medicaoAutomatica,
                'medicao_tipo' => $tipo,
                'data' => $data,
                'user_create' => $email,
            ]);

            PneuMontagemAtiva::create([
                'company_id' => $pneu->company_id,
                'pneu_id' => $pneu->id,
                'veiculo_id' => $veiculo->id,
                'posicao' => $posicao,
                'movimentacao_id' => $movimento->id,
                'montado_em' => $data,
            ]);

            $pneu->update(['situacao' => 'montado', 'obra_id' => $veiculo->obra_id, 'user_edit' => $email]);
        }, ['pneu_id' => $pneuId, 'posicao' => $posicao, 'data' => $data, 'medicao' => $medicao], $email, $chave, $veiculo->id);
    }

    public function desmontar(
        Veiculo $veiculo,
        int $pneuId,
        string $data,
        ?int $medicao,
        string $destino,
        ?string $observacao,
        ?string $email,
        ?string $chave = null,
    ): void {
        $this->registro->executar('desmontagem', $veiculo->company_id, function () use ($veiculo, $pneuId, $data, $medicao, $destino, $observacao, $email) {
            $veiculo = $this->bloquearVeiculo($veiculo->id);
            $pneu = $this->bloquearPneu($pneuId);
            $this->mesmaEmpresa($pneu, $veiculo);

            $ativa = PneuMontagemAtiva::query()
                ->where('pneu_id', $pneu->id)
                ->where('veiculo_id', $veiculo->id)
                ->lockForUpdate()
                ->first();

            if ($pneu->situacao !== 'montado' || ! $ativa) {
                throw new DomainException('Este pneu não está montado neste veículo. Atualize a tela.');
            }

            $this->validarDestino($pneu, $destino);
            [$medicaoAutomatica, $tipo] = $this->medicaoAtual($veiculo);
            $this->movimentar($pneu, [
                'tipo' => 'desmontagem',
                'veiculo_id' => $veiculo->id,
                'posicao' => $ativa->posicao,
                'medicao' => $medicao ?? $medicaoAutomatica,
                'medicao_tipo' => $tipo,
                'data' => $data,
                'observacao' => $observacao,
                'user_create' => $email,
            ]);

            $ativa->delete();
            $pneu->update(['situacao' => $destino, 'user_edit' => $email]);
        }, ['pneu_id' => $pneuId, 'data' => $data, 'medicao' => $medicao, 'destino' => $destino], $email, $chave, $veiculo->id, $observacao);
    }

    public function rodiziar(
        Veiculo $veiculo,
        int $pneuId,
        string $novaPosicao,
        string $data,
        ?int $medicao,
        ?string $email,
        ?string $chave = null,
    ): string {
        return $this->registro->executar('rodizio', $veiculo->company_id, function () use ($veiculo, $pneuId, $novaPosicao, $data, $medicao, $email) {
            $veiculo = $this->bloquearVeiculo($veiculo->id);
            $pneu = $this->bloquearPneu($pneuId);
            $this->mesmaEmpresa($pneu, $veiculo);
            $this->validarPosicao($veiculo, $novaPosicao);

            $ativa = PneuMontagemAtiva::query()
                ->where('pneu_id', $pneu->id)
                ->where('veiculo_id', $veiculo->id)
                ->lockForUpdate()
                ->first();

            if ($pneu->situacao !== 'montado' || ! $ativa) {
                throw new DomainException('Este pneu não está montado neste veículo. Atualize a tela.');
            }

            if ($ativa->posicao === $novaPosicao) {
                throw new DomainException('O pneu já está nessa posição.');
            }

            if ($this->posicaoAtiva($veiculo->id, $novaPosicao, true)) {
                throw new DomainException('A posição de destino já está ocupada. Atualize a tela.');
            }

            [$medicaoAutomatica, $tipo] = $this->medicaoAtual($veiculo);
            $posicaoAnterior = $ativa->posicao;
            $movimento = $this->movimentar($pneu, [
                'tipo' => 'rodizio',
                'veiculo_id' => $veiculo->id,
                'posicao' => $novaPosicao,
                'posicao_anterior' => $posicaoAnterior,
                'medicao' => $medicao ?? $medicaoAutomatica,
                'medicao_tipo' => $tipo,
                'data' => $data,
                'user_create' => $email,
            ]);

            $ativa->update([
                'posicao' => $novaPosicao,
                'movimentacao_id' => $movimento->id,
            ]);

            return $posicaoAnterior;
        }, ['pneu_id' => $pneuId, 'posicao' => $novaPosicao, 'data' => $data, 'medicao' => $medicao], $email, $chave, $veiculo->id);
    }

    public function trocar(
        Veiculo $veiculo,
        int $novoPneuId,
        string $posicao,
        string $data,
        ?int $medicao,
        string $destino,
        ?string $observacao,
        ?string $email,
        ?string $chave = null,
    ): array {
        return $this->registro->executar('troca', $veiculo->company_id, function () use ($veiculo, $novoPneuId, $posicao, $data, $medicao, $destino, $observacao, $email) {
            $veiculo = $this->bloquearVeiculo($veiculo->id);
            $this->validarPosicao($veiculo, $posicao);

            $ativa = $this->posicaoAtiva($veiculo->id, $posicao, true);
            if (! $ativa) {
                throw new DomainException('Não há pneu montado nessa posição. Atualize a tela.');
            }

            $ids = collect([$ativa->pneu_id, $novoPneuId])->unique()->sort()->values();
            $pneus = Pneu::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $saindo = $pneus->get($ativa->pneu_id);
            $novo = $pneus->get($novoPneuId);

            if (! $saindo || ! $novo) {
                throw new DomainException('Um dos pneus não está disponível nesta empresa.');
            }
            $ids->each(fn ($id) => $this->registro->observar($id));
            $this->mesmaEmpresa($saindo, $veiculo);
            $this->mesmaEmpresa($novo, $veiculo);

            if ($saindo->id === $novo->id) {
                throw new DomainException('Selecione um pneu diferente do que está montado.');
            }
            if ($novo->situacao !== 'estoque' || PneuMontagemAtiva::query()->where('pneu_id', $novo->id)->exists()) {
                throw new DomainException('O pneu que entra não está mais disponível no estoque. Atualize a tela.');
            }

            $this->validarDestino($saindo, $destino);

            [$medicaoAutomatica, $tipo] = $this->medicaoAtual($veiculo);
            $medicaoFinal = $medicao ?? $medicaoAutomatica;

            $this->movimentar($saindo, [
                'tipo' => 'desmontagem',
                'veiculo_id' => $veiculo->id,
                'posicao' => $posicao,
                'medicao' => $medicaoFinal,
                'medicao_tipo' => $tipo,
                'data' => $data,
                'observacao' => $observacao ?: 'Troca (saída)',
                'user_create' => $email,
            ]);
            $ativa->delete();
            $saindo->update(['situacao' => $destino, 'user_edit' => $email]);

            $entrada = $this->movimentar($novo, [
                'tipo' => 'montagem',
                'veiculo_id' => $veiculo->id,
                'posicao' => $posicao,
                'medicao' => $medicaoFinal,
                'medicao_tipo' => $tipo,
                'data' => $data,
                'observacao' => 'Troca (entrada)',
                'user_create' => $email,
            ]);
            PneuMontagemAtiva::create([
                'company_id' => $novo->company_id,
                'pneu_id' => $novo->id,
                'veiculo_id' => $veiculo->id,
                'posicao' => $posicao,
                'movimentacao_id' => $entrada->id,
                'montado_em' => $data,
            ]);
            $novo->update(['situacao' => 'montado', 'obra_id' => $veiculo->obra_id, 'user_edit' => $email]);

            return [$saindo->numero_fogo, $novo->numero_fogo];
        }, ['pneu_id' => $novoPneuId, 'posicao' => $posicao, 'data' => $data, 'medicao' => $medicao, 'destino' => $destino], $email, $chave, $veiculo->id, $observacao);
    }

    /**
     * Grava o veículo e, se a filial dele mudar, leva junto os pneus montados: pneu montado tem a filial do veículo,
     * inclusive nenhuma. Todo código que altera veiculos.obra_id precisa passar por aqui.
     */
    public function atualizarVeiculo(Veiculo $veiculo, array $data, ?string $email): void
    {
        $filial = array_key_exists('obra_id', $data) ? $data['obra_id'] : $veiculo->obra_id;
        if ((int) $filial === (int) $veiculo->obra_id) {
            $veiculo->update($data);

            return;
        }
        $this->registro->executar('mudanca_filial', $veiculo->company_id, function () use ($veiculo, $data, $filial, $email) {
            $atual = $this->bloquearVeiculo($veiculo->id);
            $ids = PneuMontagemAtiva::query()->where('veiculo_id', $atual->id)->lockForUpdate()->pluck('pneu_id');
            $pneus = Pneu::withTrashed()->where('company_id', $atual->company_id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $pneus->each(fn (Pneu $pneu) => $this->registro->observar($pneu->id));

            $atual->update($data);
            $pneus->each(fn (Pneu $pneu) => $pneu->update(['obra_id' => $filial, 'user_edit' => $email]));
        }, [], $email, null, $veiculo->id);
        $veiculo->refresh();
    }

    public function recapar(Pneu $pneu, array $data, ?string $email, ?string $chave = null): int
    {
        return $this->registro->executar('recapagem', $pneu->company_id, function () use ($pneu, $data, $email) {
            $pneu = $this->bloquearPneu($pneu->id);
            $this->garantirDesmontado($pneu, 'recapar');
            if ($pneu->situacao !== 'recapadora') {
                throw new DomainException('Envie o pneu para a recapadora antes de registrar a recapagem.');
            }
            if (! ($regras = RegrasPneus::daEmpresa($pneu->company_id))->podeRecapar($pneu->medida, $pneu->vida_atual)) {
                throw new DomainException("Este pneu já chegou ao limite de recapagens ({$regras->limiteVidas($pneu->medida)}). Sucateie o pneu ou ajuste o limite em Pneus > Regras.");
            }
            $novaVida = $pneu->vida_atual + 1;
            $this->movimentar($pneu, [
                'tipo' => 'recapagem',
                'data' => $data['data'],
                'valor' => $data['valor'] ?? null,
                'fornecedor_id' => $data['fornecedor_id'] ?? null,
                'vida_resultante' => $novaVida,
                'observacao' => $data['observacao'] ?? null,
                'user_create' => $email,
            ]);
            $pneu->update(['vida_atual' => $novaVida, 'situacao' => 'estoque', 'user_edit' => $email]);
            return $novaVida;
        }, ['pneu_id' => $pneu->id] + $data, $email, $chave, null, $data['observacao'] ?? null);
    }

    public function consertar(Pneu $pneu, array $data, ?string $email, ?string $chave = null): void
    {
        $this->registro->executar('conserto', $pneu->company_id, function () use ($pneu, $data, $email) {
            $pneu = $this->bloquearPneu($pneu->id);
            $this->garantirDesmontado($pneu, 'consertar');
            if ($pneu->situacao !== 'conserto') {
                throw new DomainException('Envie o pneu para conserto antes de registrar o serviço.');
            }
            $this->movimentar($pneu, [
                'tipo' => 'conserto',
                'data' => $data['data'],
                'valor' => $data['valor'] ?? null,
                'fornecedor_id' => $data['fornecedor_id'] ?? null,
                'observacao' => $data['observacao'] ?? null,
                'user_create' => $email,
            ]);
            $pneu->update(['situacao' => 'estoque', 'user_edit' => $email]);
        }, ['pneu_id' => $pneu->id] + $data, $email, $chave, null, $data['observacao'] ?? null);
    }

    public function sucatear(Pneu $pneu, array $data, ?string $email, ?string $chave = null): void
    {
        $this->registro->executar('sucateamento', $pneu->company_id, function () use ($pneu, $data, $email) {
            $pneu = $this->bloquearPneu($pneu->id);
            $this->garantirDesmontado($pneu, 'sucatear');
            $this->movimentar($pneu, [
                'tipo' => 'sucateamento',
                'data' => $data['data'],
                'observacao' => $data['observacao'] ?? null,
                'user_create' => $email,
            ]);
            $pneu->update(['situacao' => 'sucata', 'user_edit' => $email]);
        }, ['pneu_id' => $pneu->id] + $data, $email, $chave, null, $data['observacao'] ?? null);
    }

    public function inspecionar(Pneu $pneu, array $data, ?string $email, ?string $chave = null): void
    {
        $this->registro->executar('inspecao', $pneu->company_id, function () use ($pneu, $data, $email) {
            $pneu = $this->bloquearPneu($pneu->id);
            if ($pneu->situacao === 'sucata') {
                throw new DomainException('Pneu sucateado não pode receber nova inspeção.');
            }
            $ativa = PneuMontagemAtiva::query()->where('pneu_id', $pneu->id)->lockForUpdate()->first();
            $veiculo = $ativa ? $this->bloquearVeiculo($ativa->veiculo_id) : null;
            [$medicaoAutomatica] = $veiculo ? $this->medicaoAtual($veiculo) : [null, null];

            PneuInspecao::create(array_merge($data, [
                'company_id' => $pneu->company_id,
                'pneu_id' => $pneu->id,
                'veiculo_id' => $ativa?->veiculo_id,
                'posicao' => $ativa?->posicao,
                'medicao' => $data['medicao'] ?? $medicaoAutomatica,
                'user_create' => $email,
            ]));
        }, ['pneu_id' => $pneu->id] + $data, $email, $chave, null, $data['observacao'] ?? null);
    }

    /** Corrige a medição de um evento já registrado. O valor antigo e o motivo ficam na observação e na auditoria. */
    public function corrigirMedicao(Pneu $pneu, int $movimentacaoId, int $medicao, string $unidade, string $motivo, ?string $email, ?string $chave = null): void
    {
        $this->registro->executar('correcao_medicao', $pneu->company_id, function () use ($pneu, $movimentacaoId, $medicao, $unidade, $motivo, $email) {
            $pneu = $this->bloquearPneu($pneu->id);
            $evento = $pneu->movimentacoes()->whereKey($movimentacaoId)->whereIn('tipo', ['montagem', 'desmontagem', 'rodizio'])->lockForUpdate()->first();
            if (! $evento) {
                throw new DomainException('Este evento não existe mais ou não tem medição para corrigir.');
            }
            if ($evento->medicao === $medicao && $evento->medicao_tipo === $unidade) {
                throw new DomainException('A medição informada é igual à registrada.');
            }
            $antes = $evento->medicao === null ? 'vazia' : trim("{$evento->medicao} {$evento->medicao_tipo}");
            $this->registro->detalhar($pneu->id, 'medicao', $evento->medicao === null ? null : $antes, "{$medicao} {$unidade}");
            $evento->update([
                'medicao' => $medicao,
                'medicao_tipo' => $unidade,
                'observacao' => trim($evento->observacao."\nMedição corrigida de {$antes} para {$medicao} {$unidade} em ".now('America/Sao_Paulo')->format('d/m/Y H:i').($email ? " por {$email}" : '').": {$motivo}"),
            ]);
        }, ['pneu_id' => $pneu->id, 'movimentacao_id' => $movimentacaoId, 'medicao' => $medicao, 'unidade' => $unidade], $email, $chave, null, $motivo);
    }

    public function cadastrar(int $empresa, array $data, ?string $email): Pneu
    {
        return Pneu::query()->findOrFail($this->registro->executar('cadastro', $empresa, function () use ($empresa, $data, $email) {
            $pneu = Pneu::create(['company_id' => $empresa, 'situacao' => 'estoque', 'user_create' => $email] + $data);
            $this->registro->observar($pneu->id, novo: true);

            return $pneu->id;
        }, [], $email));
    }

    /** @param  ?string  $versao  updated_at que a tela recebeu: impede gravar por cima do que mudou depois dela */
    public function editar(Pneu $pneu, array $data, ?string $versao, ?string $email): void
    {
        $this->registro->executar('edicao', $pneu->company_id, function () use ($pneu, $data, $versao, $email) {
            $pneu = $this->bloquearPneu($pneu->id);
            if ($versao !== null && $versao !== $pneu->updated_at?->toJSON()) {
                throw new DomainException('Este pneu mudou depois que você abriu a tela. Nada foi salvo; volte ao catálogo e abra a edição de novo.');
            }
            $pneu->update(['user_edit' => $email] + $data);
        }, [], $email);
    }

    public function excluir(Pneu $pneu, ?string $email): void
    {
        $this->registro->executar('exclusao', $pneu->company_id, function () use ($pneu) {
            $pneu = $this->bloquearPneu($pneu->id);
            if ($pneu->montagemAtiva()->exists()) {
                throw new DomainException('Desmonte o pneu do veículo antes de removê-lo.');
            }
            if ($pneu->movimentacoes()->exists() || $pneu->inspecoes()->exists()) {
                throw new DomainException('Este pneu possui histórico e não pode ser removido. Sucateie-o para preservar a rastreabilidade.');
            }
            $pneu->delete();
        }, [], $email);
    }

    private function bloquearPneu(int $id): Pneu
    {
        $pneu = Pneu::query()->whereKey($id)->lockForUpdate()->first();
        if (! $pneu) {
            throw new DomainException('Este pneu não está mais no cadastro. Atualize a tela.');
        }
        $this->registro->observar($pneu->id);

        return $pneu;
    }

    private function bloquearVeiculo(int $id): Veiculo
    {
        $veiculo = Veiculo::query()->whereKey($id)->lockForUpdate()->first();
        if (! $veiculo) {
            throw new DomainException('Veículo não encontrado nesta empresa.');
        }
        return $veiculo;
    }

    private function mesmaEmpresa(Pneu $pneu, Veiculo $veiculo): void
    {
        if (! $pneu->company_id || (int) $pneu->company_id !== (int) $veiculo->company_id) {
            throw new DomainException('Pneu e veículo precisam pertencer à mesma empresa.');
        }
    }

    private function validarPosicao(Veiculo $veiculo, string $posicao): void
    {
        $layout = $veiculo->config_pneus ? config("frota_pneus.layouts.{$veiculo->config_pneus}") : null;
        if (! $layout) {
            throw new DomainException('Configure o layout de pneus do veículo antes da operação.');
        }
        $validas = collect($layout['posicoes'] ?? [])->pluck('codigo');
        if (! $validas->containsStrict($posicao)) {
            throw new DomainException('A posição informada não existe no layout deste veículo.');
        }
    }

    private function validarDestino(Pneu $pneu, string $destino): void
    {
        if ($destino === 'recapadora' && ! RegrasPneus::daEmpresa($pneu->company_id)->podeRecapar($pneu->medida, $pneu->vida_atual)) {
            throw new DomainException("O pneu {$pneu->numero_fogo} já atingiu o limite de recapagens. Escolha outro destino.");
        }
    }

    private function posicaoAtiva(int $veiculoId, string $posicao, bool $lock): ?PneuMontagemAtiva
    {
        $query = PneuMontagemAtiva::query()
            ->where('veiculo_id', $veiculoId)
            ->where('posicao', $posicao);
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->first();
    }

    private function medicaoAtual(Veiculo $veiculo): array
    {
        $usaHoras = (bool) $veiculo->tipo_hr;
        $valor = $usaHoras
            ? $veiculo->horimetros()->max('horimetro_novo')
            : $veiculo->quilometragens()->max('quilometragem_nova');
        return [$valor === null ? null : (int) $valor, $usaHoras ? 'hr' : 'km'];
    }

    private function movimentar(Pneu $pneu, array $dados): PneuMovimentacao
    {
        return PneuMovimentacao::create($dados + [
            'company_id' => $pneu->company_id,
            'pneu_id' => $pneu->id,
        ]);
    }

    private function garantirDesmontado(Pneu $pneu, string $acao): void
    {
        if ($pneu->situacao === 'sucata') {
            throw new DomainException('Pneu sucateado não pode ser alterado.');
        }
        if ($pneu->situacao === 'montado' || PneuMontagemAtiva::query()->where('pneu_id', $pneu->id)->exists()) {
            throw new DomainException("Desmonte o pneu do veículo antes de {$acao}.");
        }
    }
}
