<?php

namespace App\Services\Frota\Pneus;

use App\Models\Frota\Pneu;
use App\Models\Frota\PneuMontagemAtiva;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\Veiculo;
use App\Services\Frota\CalculadorCpkPneu;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Procura dados de pneus que se contradizem. Listar nunca altera nada.
 *
 * Só tem "correcao" o caso em que o próprio histórico mostra a resposta. Os demais dependem
 * de alguém olhar o pneu e estão explicados em docs/pneus-suporte.md.
 */
class DiagnosticoPneus
{
    public const TIPOS = [
        'montado_sem_posicao'  => ['Montado sem posição', 'O pneu consta como montado, mas não ocupa posição em nenhum veículo.'],
        'posicao_sem_montado'  => ['Posição ocupada por pneu não montado', 'O pneu ocupa uma posição, mas a situação dele é outra. A posição fica bloqueada.'],
        'veiculo_removido'     => ['Preso em veículo removido', 'O veículo foi removido com o pneu montado, e o pneu não pode mais ser usado.'],
        'pneu_removido'        => ['Removido com posição ocupada', 'O pneu foi removido, mas continua ocupando uma posição.'],
        'posicao_inexistente'  => ['Posição fora do layout', 'O layout do veículo mudou. Desmonte o pneu ou faça o rodízio para uma posição que exista.'],
        'empresa_diferente'    => ['Pneu e veículo de empresas diferentes', 'Confira a qual empresa cada um pertence antes de qualquer alteração.'],
        'filial_diferente'     => ['Pneu em filial diferente do veículo', 'O pneu montado precisa ter a filial do veículo. Sem isso, a filial do veículo não vê o pneu e encontra a posição ocupada.'],
        'vida_menor'           => ['Vida menor que a recapagem registrada', 'O cadastro mostra menos vidas do que o histórico de recapagens.'],
        'historico_incompleto' => ['Histórico incompleto', 'Falta um evento no histórico, e a rodagem desse trecho não entra no CPK.'],
        'sucata_sem_data'      => ['Sucata sem registro do sucateamento', 'Sem a data, o pneu não entra na taxa de sucateamento.'],
        'numero_parecido'      => ['Números de fogo parecidos', 'Os números só mudam nos espaços. Confira se é o mesmo pneu cadastrado duas vezes.'],
    ];

    public function __construct(private readonly CalculadorCpkPneu $calculador, private readonly RegistroOperacoes $registro) {}

    /**
     * Com a filial, só os pneus dela. O caso que depende de um veículo de fora aparece sem o nome dele e sem correção.
     *
     * @return Collection<int, array{tipo: string, pneu_id: int, numero_fogo: string, detalhe: string, correcao: ?string}>
     */
    public function listar(int $empresa, ?int $pneuId = null, ?int $filial = null): Collection
    {
        $so = fn ($q, string $coluna) => $q->when($pneuId, fn ($w) => $w->where($coluna, $pneuId))
            ->when($filial, fn ($w) => $coluna === 'id' ? $w->where('obra_id', $filial) : $w->whereIn($coluna, DB::table('pneus')->select('id')->where('obra_id', $filial)));
        $deFora = fn (?Veiculo $v) => $filial && $v && (int) $v->obra_id !== $filial;
        $vagas = $so(PneuMontagemAtiva::withoutGlobalScopes()->where('company_id', $empresa), 'pneu_id')->get()->keyBy('pneu_id');
        $daVaga = $vagas->isEmpty() ? collect() : Pneu::withoutGlobalScopes()->whereIn('id', $vagas->keys())->get()->keyBy('id');
        $veiculos = Veiculo::withoutGlobalScopes()->whereIn('id', $vagas->pluck('veiculo_id')->unique())->get(['id', 'company_id', 'obra_id', 'prefixo', 'config_pneus', 'deleted_at'])->keyBy('id');
        $soltos = $so(Pneu::withoutGlobalScopes()->where('company_id', $empresa)->whereNull('deleted_at')->where('situacao', 'montado'), 'id')
            ->whereNotIn('id', $vagas->keys())->get();
        $ultimos = $this->ultimosEventos($soltos->pluck('id')->merge($daVaga->where('situacao', '!=', 'montado')->pluck('id')));
        $filiais = DB::table('obras')->where('company_id', $empresa)->get(['id', 'nome_fantasia', 'deleted_at'])->keyBy('id');
        $achados = collect();
        $anotar = function (string $tipo, object $p, string $detalhe, ?string $correcao = null) use ($achados) {
            $achados->push(['tipo' => $tipo, 'pneu_id' => $p->id, 'numero_fogo' => (string) $p->numero_fogo, 'detalhe' => $detalhe, 'correcao' => $correcao]);
        };

        foreach ($soltos as $p) {
            $e = $ultimos->get($p->id);
            $volta = $this->vagaDoEvento($p, $e);
            $anotar('montado_sem_posicao', $p, ($e ? $this->evento($e) : 'Sem nenhum evento no histórico').($deFora($volta) ? ', em veículo fora desta filial' : ''),
                match (true) {
                    ! $volta => 'Voltar para o estoque',
                    $deFora($volta) => null,
                    default => "Montar de novo em {$volta->prefixo}, posição {$e->posicao}",
                });
        }
        foreach ($vagas as $id => $vaga) {
            $p = $daVaga[$id];
            $v = $veiculos->get($vaga->veiculo_id);
            $fora = $deFora($v);
            $onde = ($fora ? 'Veículo fora desta filial' : $v->prefixo ?? "Veículo {$vaga->veiculo_id}").", posição {$vaga->posicao}";
            if ((int) $p->company_id !== $empresa || ! $v || (int) $v->company_id !== $empresa) {
                $anotar('empresa_diferente', $p, $onde);
            } elseif ($p->deleted_at) {
                $anotar('pneu_removido', $p, $onde, $fora ? null : 'Restaurar o pneu no cadastro');
            } elseif ($p->situacao !== 'montado') {
                $montou = in_array($ultimos->get($id)?->tipo, ['montagem', 'rodizio'], true);
                $anotar('posicao_sem_montado', $p, "{$onde}; situação: {$p->situacao}", match (true) {
                    $fora => null,
                    $montou => 'Marcar o pneu como montado',
                    default => "Liberar a posição {$vaga->posicao} de {$v->prefixo}",
                });
            } elseif ($v->deleted_at) {
                $anotar('veiculo_removido', $p, $onde, $fora ? null : 'Registrar a desmontagem e devolver ao estoque');
            } elseif (! $this->posicaoExiste($v, $vaga->posicao)) {
                $anotar('posicao_inexistente', $p, $onde);
            }
            // Pode acontecer junto com a posição fora do layout. Os outros casos acertam a filial na própria correção.
            if ($p->situacao === 'montado' && ! $p->deleted_at && $v && ! $v->deleted_at && (int) $p->company_id === $empresa && (int) $v->company_id === $empresa
                && (int) $p->obra_id !== (int) $v->obra_id) {
                $nome = fn ($id) => $id ? ($filiais[$id]->nome_fantasia ?? "#{$id}").(($filiais[$id]->deleted_at ?? null) ? ' (removida)' : '') : 'sem filial';
                $anotar('filial_diferente', $p, $onde.($fora ? '' : "; pneu: {$nome($p->obra_id)}; veículo: {$nome($v->obra_id)}"), match (true) {
                    $fora => null,
                    ! $v->obra_id => 'Deixar o pneu sem filial, como o veículo',
                    ! isset($filiais[$v->obra_id]) || $filiais[$v->obra_id]->deleted_at !== null => null,
                    default => "Passar o pneu para \"{$nome($v->obra_id)}\"",
                });
            }
        }

        $pneus = $so(Pneu::withoutGlobalScopes()->where('company_id', $empresa)->whereNull('deleted_at'), 'id')
            ->toBase()->get(['id', 'numero_fogo', 'vida_atual', 'situacao'])->keyBy('id')->all();
        [$vidas, $sucateados, $incompletos] = $this->lerHistorico($so(PneuMovimentacao::withoutGlobalScopes()->where('company_id', $empresa), 'pneu_id'), $pneus);
        $iguais = [];
        foreach ($pneus as $p) {
            if (($vida = $vidas[$p->id] ?? 0) > (int) $p->vida_atual) {
                $anotar('vida_menor', $p, "Cadastro: {$p->vida_atual}; última recapagem: {$vida}ª vida", "Ajustar o cadastro para {$vida}ª vida");
            }
            if ($p->situacao === 'sucata' && ! isset($sucateados[$p->id])) {
                $anotar('sucata_sem_data', $p, 'Nenhum sucateamento no histórico');
            }
            $iguais[mb_strtoupper(preg_replace('/\s+/u', '', (string) $p->numero_fogo))][] = $p;
        }
        foreach (array_chunk($incompletos, 500) as $ids) {
            foreach ($this->calculador->emLote(Pneu::withoutGlobalScopes()->whereKey($ids)->get()) as $id => $calculo) {
                foreach ($calculo['problemas'] as $problema) {
                    if ($problema['tipo'] === 'evento') {
                        $anotar('historico_incompleto', $pneus[$id], $problema['mensagem']);
                    }
                }
            }
        }
        foreach (array_filter($iguais, fn ($g) => count($g) > 1) as $grupo) {
            $anotar('numero_parecido', $grupo[0], implode(' · ', array_map(fn ($p) => "\"{$p->numero_fogo}\"", $grupo)));
        }
        $ordem = array_flip(array_keys(self::TIPOS));

        return $achados->sortBy([fn ($a, $b) => $ordem[$a['tipo']] <=> $ordem[$b['tipo']], fn ($a, $b) => strnatcasecmp($a['numero_fogo'], $b['numero_fogo'])])->values();
    }

    /**
     * Lê os eventos uma vez só. "Incompletos" segue a mesma ordem de montagem e desmontagem do CalculadorCpkPneu,
     * que depois explica cada caso: calcular todos os pneus só para achar esses custaria segundos em frotas grandes.
     *
     * @return array{0: array<int, int>, 1: array<int, true>, 2: list<int>} maior vida, sucateados e incompletos
     */
    private function lerHistorico($consulta, array $pneus): array
    {
        $vidas = $sucateados = $incompletos = $aberto = [];
        $eventos = $consulta->whereNull('deleted_at')->whereIn('tipo', ['montagem', 'desmontagem', 'recapagem', 'sucateamento'])
            ->orderBy('data')->orderBy('id')->toBase()->select(['pneu_id', 'tipo', 'veiculo_id', 'vida_resultante'])->cursor();
        foreach ($eventos as $e) {
            $id = $e->pneu_id;
            $montado = array_key_exists($id, $aberto);
            if ($e->tipo === 'montagem') {
                $falha = $montado;
                $aberto[$id] = $e->veiculo_id;
            } else {
                $falha = $e->tipo === 'desmontagem' ? ! $montado || $aberto[$id] !== $e->veiculo_id : $montado;
                unset($aberto[$id]);
                if ($e->tipo === 'recapagem') {
                    $vidas[$id] = max($vidas[$id] ?? 0, (int) $e->vida_resultante);
                } elseif ($e->tipo === 'sucateamento') {
                    $sucateados[$id] = true;
                }
            }
            if ($falha) {
                $incompletos[$id] = true;
            }
        }
        foreach ($aberto as $id => $_) {
            if (isset($pneus[$id]) && $pneus[$id]->situacao !== 'montado') {
                $incompletos[$id] = true;
            }
        }

        return [$vidas, $sucateados, array_keys(array_intersect_key($incompletos, $pneus))];
    }

    /** Refaz o diagnóstico com o pneu bloqueado e aplica a correção sugerida. Devolve o que foi feito. Com a filial, recusa pneu de fora dela. */
    public function corrigir(int $empresa, int $pneuId, string $tipo, string $motivo, ?string $email, ?string $chave = null, ?int $filial = null): string
    {
        return $this->registro->executar('reconciliacao', $empresa, function () use ($empresa, $pneuId, $tipo, $email, $filial) {
            $pneu = Pneu::withoutGlobalScopes()->where('company_id', $empresa)->whereKey($pneuId)->lockForUpdate()->first();
            if ($pneu && $filial && (int) $pneu->obra_id !== $filial) {
                throw new DomainException('Este pneu não é da filial selecionada. Troque para a filial dele ou para a visão geral da empresa.');
            }
            $achado = $pneu ? $this->listar($empresa, $pneuId, $filial)->firstWhere('tipo', $tipo) : null;
            if (! $achado) {
                throw new DomainException('Este problema não existe mais. Atualize a tela.');
            }
            if (! $achado['correcao']) {
                throw new DomainException('Este caso precisa ser conferido por uma pessoa e não tem correção automática.');
            }
            $this->registro->observar($pneuId);
            $vaga = PneuMontagemAtiva::withoutGlobalScopes()->where('pneu_id', $pneuId)->lockForUpdate()->first();
            // Continuar no veículo inclui ter a filial dele; sem isso, a correção de um problema criaria outro.
            $noVeiculo = fn () => ['obra_id' => $this->filialNoVeiculo($pneu, $this->bloquearVeiculo($vaga->veiculo_id)), 'user_edit' => $email];
            match ($tipo) {
                'montado_sem_posicao' => $this->devolverPosicao($pneu, $email),
                'posicao_sem_montado' => in_array($this->ultimosEventos(collect([$pneuId]))->get($pneuId)?->tipo, ['montagem', 'rodizio'], true)
                    ? $pneu->update(['situacao' => 'montado'] + $noVeiculo()) : $vaga->delete(),
                'filial_diferente'    => $pneu->update($noVeiculo()),
                'veiculo_removido'    => $this->tirarDoVeiculoRemovido($pneu, $vaga, $email),
                'pneu_removido'       => $pneu->fill($noVeiculo())->restore(),
                'vida_menor'          => $pneu->update(['vida_atual' => (int) $pneu->movimentacoes()->withoutGlobalScopes()->whereNull('deleted_at')->where('tipo', 'recapagem')->max('vida_resultante'), 'user_edit' => $email]),
            };

            return $achado['correcao'];
        }, ['pneu_id' => $pneuId, 'problema' => $tipo], $email, $chave, null, $motivo);
    }

    private function devolverPosicao(Pneu $pneu, ?string $email): void
    {
        $e = $this->ultimosEventos(collect([$pneu->id]))->get($pneu->id);
        $veiculo = $e?->veiculo_id ? $this->bloquearVeiculo($e->veiculo_id) : null;
        if (! $veiculo || ! $this->vagaDoEvento($pneu, $e)) {
            $pneu->update(['situacao' => 'estoque', 'user_edit' => $email]);

            return;
        }
        PneuMontagemAtiva::create(['company_id' => $pneu->company_id, 'pneu_id' => $pneu->id, 'veiculo_id' => $e->veiculo_id, 'posicao' => $e->posicao,
            'movimentacao_id' => $e->id, 'montado_em' => $e->data]);
        $pneu->update(['obra_id' => $this->filialNoVeiculo($pneu, $veiculo), 'user_edit' => $email]);
    }

    /** A do veículo. Se ele ou a filial dele foi removido, o pneu fica na que está, para alguém conferir. */
    private function filialNoVeiculo(Pneu $pneu, ?Veiculo $veiculo): ?int
    {
        $vale = $veiculo && (! $veiculo->obra_id || DB::table('obras')->where('id', $veiculo->obra_id)->whereNull('deleted_at')->exists());

        return $vale ? $veiculo->obra_id : $pneu->obra_id;
    }

    /** Evita que o veículo seja removido ou mude de filial no meio da correção. */
    private function bloquearVeiculo(int $id): ?Veiculo
    {
        return Veiculo::withoutGlobalScopes()->whereNull('deleted_at')->whereKey($id)->lockForUpdate()->first();
    }

    /** O veículo já não recebe operações; a desmontagem usa a última medição que ele teve. */
    private function tirarDoVeiculoRemovido(Pneu $pneu, PneuMontagemAtiva $vaga, ?string $email): void
    {
        $medidas = $this->calculador->medicoesAtuais(collect([$vaga->veiculo_id]))[$vaga->veiculo_id];
        PneuMovimentacao::create(['company_id' => $pneu->company_id, 'pneu_id' => $pneu->id, 'tipo' => 'desmontagem', 'veiculo_id' => $vaga->veiculo_id, 'posicao' => $vaga->posicao,
            'medicao' => $medidas[$medidas['unidade']], 'medicao_tipo' => $medidas['unidade'], 'data' => now('America/Sao_Paulo')->toDateString(),
            'observacao' => 'Correção de dados: veículo removido', 'user_create' => $email]);
        $vaga->delete();
        $pneu->update(['situacao' => 'estoque', 'user_edit' => $email]);
    }

    /** Veículo em que a última montagem ainda pode ser refeita, ou null. */
    private function vagaDoEvento(Pneu $pneu, ?PneuMovimentacao $e): ?Veiculo
    {
        if (! $e || ! in_array($e->tipo, ['montagem', 'rodizio'], true) || ! $e->veiculo_id || ! $e->posicao) {
            return null;
        }
        $v = Veiculo::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $pneu->company_id)->find($e->veiculo_id);
        $ocupada = $v && PneuMontagemAtiva::withoutGlobalScopes()->where('veiculo_id', $v->id)->where('posicao', $e->posicao)->exists();

        return $v && ! $ocupada && $this->posicaoExiste($v, $e->posicao) ? $v : null;
    }

    private function posicaoExiste(Veiculo $v, string $posicao): bool
    {
        return collect(config("frota_pneus.layouts.{$v->config_pneus}.posicoes", []))->pluck('codigo')->containsStrict($posicao);
    }

    /** Último evento na ordem em que foram registrados, que é a ordem em que o sistema mudou o pneu. */
    private function ultimosEventos(Collection $pneuIds): Collection
    {
        $ids = PneuMovimentacao::withoutGlobalScopes()->whereNull('deleted_at')->whereIn('pneu_id', $pneuIds)->where('tipo', '!=', 'compra')
            ->groupBy('pneu_id')->selectRaw('MAX(id) as id')->toBase()->pluck('id');

        return PneuMovimentacao::withoutGlobalScopes()->whereIn('id', $ids)->get()->keyBy('pneu_id');
    }

    private function evento(PneuMovimentacao $e): string
    {
        return "Último evento: {$e->tipo} em ".$e->data?->format('d/m/Y');
    }
}
