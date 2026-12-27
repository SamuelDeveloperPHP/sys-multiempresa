<?php

namespace App\Services\Frota\Defeitos;

use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoEvento;
use App\Models\Frota\DefeitoPolitica;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoManutencao;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tudo o que acontece com o defeito depois de registrado. Cada mudança bloqueia o defeito, confere a
 * situação de novo e grava o histórico na mesma transação.
 */
class TratamentoDefeitos
{
    private const FUSO = 'America/Sao_Paulo';

    /** Mudança que veio da manutenção: vale mesmo se o veículo já mudou de filial. */
    private bool $pelaManutencao = false;

    /**
     * @param  array{status?: string, texto?: ?string, gravidade?: string, prazo_em?: ?string, responsavel_id?: ?int, lido?: bool}  $dados
     */
    public function alterar(Defeito $defeito, array $dados): Defeito
    {
        return $this->bloqueado($defeito, function (Defeito $d) use ($dados) {
            $texto = trim((string) ($dados['texto'] ?? '')) ?: null;
            if (array_key_exists('lido', $dados)) {
                $d->lido = (bool) $dados['lido'];
            }
            if (isset($dados['status']) && $dados['status'] !== $d->status) {
                $this->mudarSituacao($d, $dados['status'], $texto);
            }
            if ((isset($dados['gravidade']) && $dados['gravidade'] !== $d->gravidade) || array_key_exists('prazo_em', $dados) || array_key_exists('responsavel_id', $dados)) {
                $this->exigirAberto($d);
            }
            if (isset($dados['gravidade']) && $dados['gravidade'] !== $d->gravidade) {
                $this->anotar($d, 'gravidade', $d->gravidade, $dados['gravidade'], $texto);
                $d->gravidade = $dados['gravidade'];
                if (! $d->prazo_manual) {
                    $this->definirPrazo($d, $this->prazoAutomatico($d, $d->created_at));
                }
            }
            if (array_key_exists('prazo_em', $dados)) {
                $this->mudarPrazo($d, $dados['prazo_em'], $texto);
            }
            if (array_key_exists('responsavel_id', $dados)) {
                $this->mudarResponsavel($d, $dados['responsavel_id'] ? (int) $dados['responsavel_id'] : null);
            }
        });
    }

    public function comentar(Defeito $defeito, string $texto): void
    {
        $this->bloqueado($defeito, fn (Defeito $d) => $this->anotar($d, 'comentario', null, null, $texto));
    }

    public function registrarFoto(Defeito $defeito, string $momento, bool $removida = false): void
    {
        $nome = $momento === 'conserto' ? 'Foto do conserto' : 'Foto do defeito';
        $this->bloqueado($defeito, fn (Defeito $d) => $this->anotar($d, 'foto', $removida ? $nome : null, $removida ? null : $nome));
    }

    public function abrirManutencao(Defeito $defeito): VeiculoManutencao
    {
        $nova = null;
        $this->bloqueado($defeito, function (Defeito $d) use (&$nova) {
            $this->exigirSemManutencao($d);
            $veiculo = Veiculo::query()->findOrFail($d->veiculo_id);
            $peca = $d->parte_nome ? $this->rotuloDaPeca($d) : null;
            $nova = VeiculoManutencao::create([
                'veiculo_id'       => $veiculo->id,
                'id_obra'          => $veiculo->obra_id,
                'tipo'             => 'Corretiva',
                'situacao'         => 1, // Pendente
                'data_de_execucao' => now(self::FUSO)->toDateString(),
                'descricao'        => $this->descricaoNaManutencao($d, $peca),
                'user_create'      => Auth::user()?->email,
            ]);
            $this->vincular($d, $nova, 'Manutenção corretiva aberta');
        });

        return $nova;
    }

    /** Uma manutenção pode cuidar de vários defeitos do mesmo veículo. */
    public function usarManutencao(Defeito $defeito, int $manutencaoId): void
    {
        $this->bloqueado($defeito, function (Defeito $d) use ($manutencaoId) {
            $this->exigirSemManutencao($d);
            $m = VeiculoManutencao::query()->where('veiculo_id', $d->veiculo_id)->whereIn('situacao', [1, 2])->lockForUpdate()->find($manutencaoId);
            if (! $m) {
                throw new DomainException('Esta manutenção não está mais em aberto neste veículo. Atualize a tela.');
            }
            $m->update([
                'descricao' => trim($m->descricao."\n\n".$this->descricaoNaManutencao($d, $d->parte_nome ? $this->rotuloDaPeca($d) : null)),
                'user_edit' => Auth::user()?->email,
            ]);
            $this->vincular($d, $m, 'Incluído em uma manutenção já aberta');
        });
    }

    /**
     * Mantém os defeitos de acordo com a manutenção: concluída resolve, cancelada ou removida devolve
     * para "aberto", e voltar atrás desfaz. Chamado pelo model, para valer em qualquer tela.
     */
    public function aoMudarManutencao(VeiculoManutencao $m, ?int $antes, bool $removida = false): void
    {
        $ids = DB::table('frota_defeito_manutencao')->where('manutencao_id', $m->id)->orderBy('defeito_id')->pluck('defeito_id');
        $this->pelaManutencao = true;
        try {
            foreach (Defeito::withoutGlobalScopes()->where('company_id', $m->company_id)->whereNull('deleted_at')->whereKey($ids)->orderBy('id')->get() as $defeito) {
                $this->bloqueado($defeito, function (Defeito $d) use ($m, $antes, $removida) {
                    $atual = $d->manutencao_id === $m->id;
                    $situacao = $removida ? 4 : (int) $m->situacao;
                    if ($situacao === 4 && $atual && $d->emAberto()) {
                        $d->manutencao_id = null;
                        $this->anotar($d, 'manutencao', "#{$m->id}", null, $removida ? 'Manutenção removida' : 'Manutenção cancelada', $m->id);
                        $this->trocarSituacao($d, Defeito::STATUS_ABERTO, null, $m->id);
                    } elseif ($situacao === 3 && $atual && $d->emAberto()) {
                        $d->fill(['solucao' => "Manutenção #{$m->id} concluída.", 'encerrado_em' => $this->conclusaoDaManutencao($d, $m), 'encerrado_por' => Auth::id()]);
                        $this->trocarSituacao($d, Defeito::STATUS_RESOLVIDO, $d->solucao, $m->id);
                    } elseif (in_array($situacao, [1, 2], true) && $antes === 3 && $atual && $d->status === Defeito::STATUS_RESOLVIDO && $this->resolvidoPor($d, $m)) {
                        $d->fill(['solucao' => null, 'encerrado_em' => null, 'encerrado_por' => null]);
                        $this->trocarSituacao($d, Defeito::STATUS_EM_ANDAMENTO, 'Manutenção reaberta', $m->id);
                    } elseif (in_array($situacao, [1, 2], true) && $antes === 4 && $d->manutencao_id === null && $d->status === Defeito::STATUS_ABERTO) {
                        $this->vincular($d, $m, 'Manutenção retomada');
                    }
                });
            }
        } finally {
            $this->pelaManutencao = false;
        }
    }

    /** Quem pode cuidar de defeitos: usuário ativo com permissão de editar neste módulo. */
    public function responsaveis(int $empresa): Collection
    {
        return User::query()->where('is_active', true)
            ->whereHas('modulePermissions', fn ($q) => $q->where('company_id', $empresa)->where('can_edit', true)
                ->whereHas('module', fn ($m) => $m->where('is_active', true)->where('slug', 'frota.defeitos-3d')))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function prazoAutomatico(Defeito $d, ?CarbonInterface $desde): Carbon
    {
        return Carbon::parse($desde ?? now())->addHours(DefeitoPolitica::daEmpresa((int) $d->company_id)[$d->gravidade] ?? 168);
    }

    // ---------------------------------------------------------------------

    private function bloqueado(Defeito $defeito, callable $acao): Defeito
    {
        return DB::transaction(function () use ($defeito, $acao) {
            $d = ($this->pelaManutencao ? Defeito::withoutGlobalScopes()->whereNull('deleted_at') : Defeito::query())->lockForUpdate()->findOrFail($defeito->id);
            $acao($d);
            if ($d->isDirty()) {
                $d->user_edit = Auth::user()?->email;
                $this->pelaManutencao ? $d->saveQuietly() : $d->save();
            }

            return $d;
        }, 3);
    }

    private function mudarSituacao(Defeito $d, string $nova, ?string $texto): void
    {
        if (! in_array($nova, Defeito::TRANSICOES[$d->status], true)) {
            throw new DomainException('O defeito está '.mb_strtolower(Defeito::SITUACOES[$d->status]).' e não pode passar direto para '.mb_strtolower(Defeito::SITUACOES[$nova]).'. Atualize a tela.');
        }
        $encerra = in_array($nova, [Defeito::STATUS_RESOLVIDO, Defeito::STATUS_CANCELADO], true);
        $reabre = ! $d->emAberto();
        if (($encerra || $reabre) && ! $texto) {
            throw new DomainException($nova === Defeito::STATUS_RESOLVIDO ? 'Conte o que foi feito para resolver.' : ($encerra ? 'Informe o motivo do cancelamento.' : 'Informe por que o defeito está sendo reaberto.'));
        }
        if (! $encerra && ! $reabre && $nova === Defeito::STATUS_ABERTO && $d->manutencao_id) {
            throw new DomainException('Este defeito tem uma manutenção em aberto. Cancele a manutenção para ele voltar a "aberto".');
        }
        if ($encerra) {
            $d->fill(['solucao' => $texto, 'encerrado_em' => now(), 'encerrado_por' => Auth::id()]);
        } elseif ($reabre) {
            // Começa um tratamento novo: outro prazo e, se precisar, outra manutenção. A anterior continua no histórico.
            $d->fill(['solucao' => null, 'encerrado_em' => null, 'encerrado_por' => null, 'manutencao_id' => null, 'prazo_manual' => false]);
        }
        $this->trocarSituacao($d, $nova, $texto);
        if ($reabre) {
            $this->definirPrazo($d, $this->prazoAutomatico($d, now()));
        }
    }

    private function trocarSituacao(Defeito $d, string $nova, ?string $texto, ?int $manutencaoId = null): void
    {
        if ($d->status === $nova) {
            return;
        }
        $this->anotar($d, 'situacao', $d->status, $nova, $texto, $manutencaoId);
        $d->status = $nova;
    }

    private function mudarPrazo(Defeito $d, ?string $valor, ?string $texto): void
    {
        if ($valor === null) {
            $d->prazo_manual = false;
            $this->definirPrazo($d, $this->prazoAutomatico($d, $d->created_at), $texto);

            return;
        }
        $novo = Carbon::parse($valor)->setTimezone(config('app.timezone'));
        if ($d->prazo_em && $novo->equalTo($d->prazo_em)) {
            return;
        }
        if ($novo->isPast()) {
            throw new DomainException('O novo prazo precisa ser uma data futura.');
        }
        if (! $texto) {
            throw new DomainException('Informe por que o prazo está mudando.');
        }
        $d->prazo_manual = true;
        $this->definirPrazo($d, $novo, $texto);
    }

    private function definirPrazo(Defeito $d, Carbon $novo, ?string $texto = null): void
    {
        $novo = $novo->startOfSecond();
        if ($d->prazo_em && $novo->equalTo($d->prazo_em)) {
            return;
        }
        $this->anotar($d, 'prazo', $d->prazo_em?->toIso8601String(), $novo->toIso8601String(), $texto);
        $d->prazo_em = $novo;
    }

    private function mudarResponsavel(Defeito $d, ?int $id): void
    {
        if ($id === $d->responsavel_id) {
            return;
        }
        $novo = $id ? $this->responsaveis((int) $d->company_id)->firstWhere('id', $id) : null;
        if ($id && ! $novo) {
            throw new DomainException('Esta pessoa não pode cuidar de defeitos nesta empresa.');
        }
        $this->anotar($d, 'responsavel', $d->responsavel?->name, $novo?->name);
        $d->responsavel_id = $id;
    }

    private function exigirAberto(Defeito $d): void
    {
        if (! $d->emAberto()) {
            throw new DomainException('Este defeito já foi encerrado. Reabra para alterar.');
        }
    }

    private function exigirSemManutencao(Defeito $d): void
    {
        if ($d->manutencao_id) {
            throw new DomainException('Este defeito já tem uma manutenção.');
        }
        if (! $d->emAberto()) {
            throw new DomainException('Defeito resolvido ou cancelado não gera manutenção.');
        }
    }

    private function vincular(Defeito $d, VeiculoManutencao $m, string $texto): void
    {
        DB::table('frota_defeito_manutencao')->insertOrIgnore(['defeito_id' => $d->id, 'manutencao_id' => $m->id]);
        $this->anotar($d, 'manutencao', null, "#{$m->id}", $texto, $m->id);
        $d->fill(['manutencao_id' => $m->id, 'lido' => true]);
        $this->trocarSituacao($d, Defeito::STATUS_EM_ANDAMENTO, null, $m->id);
    }

    private function anotar(Defeito $d, string $tipo, ?string $de, ?string $para, ?string $texto = null, ?int $manutencaoId = null): void
    {
        $evento = new DefeitoEvento(['company_id' => $d->company_id, 'defeito_id' => $d->id, 'user_id' => Auth::id(), 'ator' => Auth::user()?->name,
            'tipo' => $tipo, 'de' => $de, 'para' => $para, 'texto' => $texto, 'manutencao_id' => $manutencaoId]);
        $this->pelaManutencao ? $evento->saveQuietly() : $evento->save();
    }

    /** Resolvido pela conclusão desta manutenção, e não por alguém na tela de defeitos. */
    private function resolvidoPor(Defeito $d, VeiculoManutencao $m): bool
    {
        $ultima = DefeitoEvento::withoutGlobalScopes()->where('defeito_id', $d->id)->where('tipo', 'situacao')->latest('id')->first();

        return $ultima?->manutencao_id === $m->id;
    }

    /** Quem conclui a manutenção dias depois informa a data real; ela vale para o tempo de reparo. */
    private function conclusaoDaManutencao(Defeito $d, VeiculoManutencao $m): Carbon
    {
        if (! $m->data_conclusao) {
            return now();
        }
        $fim = Carbon::parse($m->data_conclusao->toDateString(), self::FUSO)->endOfDay()->startOfSecond()->setTimezone(config('app.timezone'));

        return $fim->min(now())->max($d->created_at);
    }

    private function descricaoNaManutencao(Defeito $d, ?string $peca): string
    {
        return "Defeito 3D #{$d->id}: {$d->tipo}".($peca ? " em {$peca}" : '')."\n{$d->descricao}";
    }

    private function rotuloDaPeca(Defeito $d): string
    {
        return Modelo3D::query()->find($d->modelo_3d_id)?->nomesDasPecas()[$d->parte_nome]['rotulo'] ?? str_replace('_', ' ', $d->parte_nome);
    }
}
