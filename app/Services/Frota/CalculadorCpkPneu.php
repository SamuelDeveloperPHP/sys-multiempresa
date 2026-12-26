<?php

namespace App\Services\Frota;

use App\Models\Frota\Pneu;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoHorimetro;
use App\Models\Frota\VeiculoQuilometragem;
use Illuminate\Support\Collection;

/**
 * Calcula o CPK (Custo Por Quilometro) dos pneus — a metrica-rainha da gestao
 * de pneus.
 *
 *   CPK = custo_total / rodado
 *   custo_total = valor_compra + Σ recapagens + Σ consertos
 *   rodado      = Σ (medicao_saida − medicao_entrada) de cada intervalo montado
 *
 * O "rodado" vem do ledger (pneu_movimentacoes): cada montagem abre um intervalo
 * e a desmontagem fecha. Rodizio NAO fecha (o pneu segue montado, so muda de
 * posicao). Se ainda esta montado, soma ate a medicao atual do veiculo (max —
 * mesma fonte do cabecalho/depreciacao).
 *
 * Intervalo invalido (medicao que volta para tras, falta ou muda de unidade)
 * fica FORA da soma e aparece em "problemas"; "parcial" avisa que o rodado, e
 * por isso o CPK, nao cobre a vida toda do pneu. Km e horas nunca se somam: o
 * pneu que rodou nas duas unidades fica sem CPK, porque o custo e um so.
 *
 * Em ativo horimetrado o "CPK" e, na pratica, custo por hora (CPH).
 */
class CalculadorCpkPneu
{
    public function calcular(Pneu $pneu): array
    {
        return $this->emLote(collect([$pneu]))[$pneu->id];
    }

    /**
     * Mesmo numero de consultas para 1 ou 500 pneus.
     *
     * @param  Collection<int, Pneu>  $pneus  ja filtrados pela empresa
     * @return array<int, array> por id do pneu
     */
    public function emLote(Collection $pneus): array
    {
        // Linhas simples em vez de models: com milhares de eventos, os casts custam mais que a consulta.
        $movs = PneuMovimentacao::withoutGlobalScopes()->whereIn('pneu_id', $pneus->pluck('id'))->whereNull('deleted_at')
            ->orderBy('data')->orderBy('id')->toBase()
            ->get(['id', 'pneu_id', 'tipo', 'veiculo_id', 'medicao', 'medicao_tipo', 'data', 'valor'])
            ->each(function (object $m) {
                $m->id = (int) $m->id;
                $m->veiculo_id = $m->veiculo_id === null ? null : (int) $m->veiculo_id;
                $m->medicao = $m->medicao === null ? null : (int) $m->medicao;
            })->groupBy('pneu_id');
        $veiculos = $this->medicoesAtuais($movs->flatten(1)->where('tipo', 'montagem')->pluck('veiculo_id')->filter()->unique());

        return $pneus->mapWithKeys(fn (Pneu $p) => [$p->id => $this->doPneu($p, $movs->get($p->id, collect()), $veiculos)])->all();
    }

    private function doPneu(Pneu $pneu, Collection $movs, array $veiculos): array
    {
        $recap = (float) $movs->where('tipo', 'recapagem')->sum('valor');
        $conserto = (float) $movs->where('tipo', 'conserto')->sum('valor');
        $compra = (float) ($pneu->valor_compra ?? 0);
        $total = $compra + $recap + $conserto;

        $rodado = ['km' => 0, 'hr' => 0];
        $unidade = null;
        $intervalos = $problemas = [];
        $aberto = null; // montagem ainda sem desmontagem
        $maior = null;  // maior medicao vista desde a montagem

        foreach ($movs as $m) {
            if ($m->tipo === 'montagem') {
                if ($aberto) {
                    $problemas[] = $this->problema('evento', "Montagem em {$this->dia($m)} sem a desmontagem da anterior, de {$this->dia($aberto)}", $m);
                }
                [$aberto, $maior] = [$m, $m->medicao];
                $unidade = $m->medicao_tipo ?? $unidade;
            } elseif ($m->tipo === 'rodizio' && $aberto) {
                if ($m->medicao !== null && $maior !== null && $m->medicao < $maior) {
                    $problemas[] = $this->problema('regressiva', "Rodízio em {$this->dia($m)} com {$this->n($m->medicao)}, menos que os {$this->n($maior)} de antes", $m, descartado: false);
                }
                $maior = max($maior ?? 0, $m->medicao ?? 0) ?: $maior;
            } elseif ($m->tipo === 'desmontagem') {
                if (! $aberto) {
                    $problemas[] = $this->problema('evento', "Desmontagem em {$this->dia($m)} sem a montagem", $m);
                    continue;
                }
                $de = $aberto->medicao_tipo ?? $m->medicao_tipo ?? 'km';
                $ate = $m->medicao_tipo ?? $de;
                if ($aberto->veiculo_id !== $m->veiculo_id) {
                    $problemas[] = $this->problema('evento', "Desmontagem em {$this->dia($m)} de um veículo diferente do da montagem", $m);
                } elseif ($de !== $ate) {
                    $problemas[] = $this->problema('unidade', "Montado com medição em {$de} e desmontado em {$this->dia($m)} com medição em {$ate}", $m);
                } elseif ($aberto->medicao === null || $m->medicao === null) {
                    $falta = $aberto->medicao === null ? $aberto : $m;
                    $problemas[] = $this->problema('sem_medicao', ($falta === $m ? 'Desmontagem' : 'Montagem')." em {$this->dia($falta)} sem medição", $falta);
                } elseif ($m->medicao < $aberto->medicao) {
                    $problemas[] = $this->problema('regressiva', "Desmontagem em {$this->dia($m)} com {$this->n($m->medicao)} {$de}, menos que os {$this->n($aberto->medicao)} {$de} da montagem", $m);
                } else {
                    if ($maior !== null && $m->medicao < $maior) {
                        $problemas[] = $this->problema('regressiva', "Desmontagem em {$this->dia($m)} com {$this->n($m->medicao)}, menos que os {$this->n($maior)} do rodízio", $m, descartado: false);
                    }
                    $rodado[$de] += $intervalos[] = $m->medicao - $aberto->medicao;
                }
                $aberto = null;
            } elseif (in_array($m->tipo, ['recapagem', 'sucateamento'], true) && $aberto) {
                $problemas[] = $this->problema('evento', ($m->tipo === 'recapagem' ? 'Recapagem' : 'Sucateamento')." em {$this->dia($m)} sem a desmontagem", $m);
                $aberto = null;
            }
        }

        if ($aberto && $pneu->situacao === 'montado') {
            $v = $veiculos[$aberto->veiculo_id] ?? null;
            $de = $aberto->medicao_tipo ?? $v['unidade'] ?? 'km';
            $atual = $v[$de] ?? null;
            if ($aberto->medicao === null) {
                $problemas[] = $this->problema('sem_medicao', "Montagem em {$this->dia($aberto)} sem medição", $aberto);
            } elseif ($v && $v['unidade'] !== $de) {
                $problemas[] = $this->problema('unidade', "Montado com medição em {$de}, mas o veículo agora é medido em {$v['unidade']}", $aberto);
            } elseif ($atual === null) {
                // Falta no veiculo, nao no pneu: um alerta por pneu so repetiria a mesma causa.
                $problemas[] = $this->problema('veiculo_sem_medicao', 'O veículo ainda não tem medição registrada', null);
            } elseif ($atual < $aberto->medicao) {
                $problemas[] = $this->problema('regressiva', "Montado com {$this->n($aberto->medicao)} {$de}, mas o veículo está com {$this->n($atual)} {$de}", $aberto);
            } else {
                $rodado[$de] += $intervalos[] = $atual - $aberto->medicao;
            }
            $unidade ??= $de;
        }

        $misto = $rodado['km'] > 0 && $rodado['hr'] > 0;
        $unidade = ($unidade ?? 'km') === 'hr' ? 'hr' : 'km';
        if ($rodado[$unidade] === 0 && ! $misto && array_sum($rodado) > 0) {
            $unidade = $rodado['km'] > 0 ? 'km' : 'hr';
        }
        if ($misto) {
            $problemas[] = $this->problema('misto', "Rodou {$this->n($rodado['km'])} km e {$this->n($rodado['hr'])} h; não dá para calcular um custo único", null);
        }

        return [
            'custo_compra'       => round($compra, 2),
            'custo_recapagens'   => round($recap, 2),
            'custo_consertos'    => round($conserto, 2),
            'custo_total'        => round($total, 2),
            'rodado'             => $rodado[$unidade],
            'rodado_por_unidade' => $rodado,
            'unidade'            => $unidade,
            'cpk'                => ! $misto && $rodado[$unidade] > 0 ? round($total / $rodado[$unidade], 4) : null,
            'cpk_label'          => $unidade === 'hr' ? 'R$/h' : 'R$/km',
            'intervalos'         => $intervalos,
            'parcial'            => collect($problemas)->contains('descartado', true),
            'problemas'          => $problemas,
        ];
    }

    /** @param ?object $m evento a corrigir na ficha */
    private function problema(string $tipo, string $mensagem, ?object $m, bool $descartado = true): array
    {
        return ['tipo' => $tipo, 'mensagem' => $mensagem, 'movimentacao_id' => $m?->id, 'descartado' => $descartado && $tipo !== 'misto'];
    }

    private function dia(object $m): string
    {
        return $m->data ? implode('/', array_reverse(explode('-', substr((string) $m->data, 0, 10)))) : 'data desconhecida';
    }

    private function n(int $valor): string
    {
        return number_format($valor, 0, ',', '.');
    }

    /** @return array<int, array{unidade: string, km: ?int, hr: ?int}> maior medicao e unidade de cada veiculo */
    public function medicoesAtuais(Collection $veiculoIds): array
    {
        if ($veiculoIds->isEmpty()) {
            return [];
        }
        $max = fn (string $modelo, string $coluna) => $modelo::withoutGlobalScopes()->whereIn('veiculo_id', $veiculoIds)
            ->groupBy('veiculo_id')->selectRaw("veiculo_id, MAX({$coluna}) as maior")->toBase()->pluck('maior', 'veiculo_id');
        $km = $max(VeiculoQuilometragem::class, 'quilometragem_nova');
        $hr = $max(VeiculoHorimetro::class, 'horimetro_novo');

        return Veiculo::withoutGlobalScopes()->whereKey($veiculoIds)->get(['id', 'tipo_hr'])->mapWithKeys(fn ($v) => [$v->id => [
            'unidade' => $v->tipo_hr ? 'hr' : 'km',
            'km' => isset($km[$v->id]) ? (int) $km[$v->id] : null,
            'hr' => isset($hr[$v->id]) ? (int) $hr[$v->id] : null,
        ]])->all();
    }
}
