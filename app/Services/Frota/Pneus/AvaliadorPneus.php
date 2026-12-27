<?php

namespace App\Services\Frota\Pneus;

use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuInspecao;
use App\Models\Frota\PneuMontagemAtiva;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\Veiculo;
use App\Services\Frota\CalculadorCpkPneu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compara os pneus de uma empresa com as regras dela e mantém os alertas em dia:
 * abre o que é novo, atualiza o que mudou e resolve o que deixou de valer.
 */
class AvaliadorPneus
{
    public function __construct(private readonly CalculadorCpkPneu $calculador) {}

    /** Depois de uma operação: só os pneus tocados e o estoque (null = todos). Um erro aqui nunca desfaz a operação. */
    public function depoisDe(int $companyId, ?array $pneuIds): void
    {
        try {
            $this->avaliar($companyId, $pneuIds);
        } catch (\Throwable $erro) {
            report($erro); // a avaliação diária corrige o atraso
        }
    }

    /** @return array{abertos: int, resolvidos: int} */
    public function avaliar(int $companyId, ?array $pneuIds = null): array
    {
        $condicoes = $this->condicoes($companyId, $pneuIds)->keyBy('chave_aberta');

        return DB::transaction(function () use ($companyId, $pneuIds, $condicoes) {
            $abertos = PneuAlerta::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('resolvido_em')
                ->when($pneuIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('pneu_id', $pneuIds)->orWhere('tipo', 'estoque_minimo')))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('chave_aberta');

            foreach ($abertos as $chave => $alerta) {
                if ($condicao = $condicoes->get($chave)) {
                    $this->atualizar($alerta, $condicao);
                } else {
                    $alerta->update(['resolvido_em' => now(), 'chave_aberta' => null]);
                }
            }

            $novos = $condicoes->diffKeys($abertos)->map(fn ($c) => $c + [
                'company_id' => $companyId, 'aberto_em' => now(), 'created_at' => now(), 'updated_at' => now(),
            ])->values();
            // Duas avaliações ao mesmo tempo: a chave única faz a segunda ignorar o que a primeira abriu.
            $criados = $novos->chunk(200)->sum(fn ($lote) => PneuAlerta::withoutGlobalScopes()->insertOrIgnore($lote->values()->all()));

            return ['abertos' => $criados, 'resolvidos' => $abertos->diffKeys($condicoes)->count()];
        }, 3);
    }

    private function atualizar(PneuAlerta $alerta, array $condicao): void
    {
        $ordem = array_flip(PneuAlerta::SEVERIDADES);
        $alerta->fill($condicao);
        if ($ordem[$condicao['severidade']] < $ordem[$alerta->getOriginal('severidade')]) {
            // Piorou: volta a pedir atenção, mesmo que alguém já tivesse reconhecido.
            $alerta->fill(['agravado_em' => now(), 'avisado_em' => null, 'reconhecido_em' => null, 'reconhecido_por' => null, 'reconhecido_obs' => null]);
        }
        if ($alerta->isDirty()) {
            $alerta->save();
        }
    }

    /** O que está fora das regras agora, sem gravar nada. */
    public function condicoes(int $companyId, ?array $pneuIds = null): Collection
    {
        $regras = RegrasPneus::daEmpresa($companyId);
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
        $lista = collect();

        Pneu::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')->where('situacao', '!=', 'sucata')
            ->when($pneuIds !== null, fn ($q) => $q->whereKey($pneuIds))
            ->chunkById(500, function ($pneus) use ($companyId, $regras, $hoje, $lista) {
                $ids = $pneus->modelKeys();
                $montagens = PneuMontagemAtiva::withoutGlobalScopes()->where('company_id', $companyId)->whereIn('pneu_id', $ids)->get()->keyBy('pneu_id');
                $veiculos = Veiculo::withoutGlobalScopes()->where('company_id', $companyId)->whereIn('id', $montagens->pluck('veiculo_id'))
                    ->get(['id', 'prefixo', 'config_pneus'])->keyBy('id');
                $leituras = $this->leituras($ids, $montagens);
                $medicoes = $this->calculador->emLote($pneus);
                foreach ($pneus as $pneu) {
                    $montagem = $montagens->get($pneu->id);
                    $lista->push(...$this->doPneu($pneu, $montagem, $montagem ? $veiculos->get($montagem->veiculo_id) : null, ($leituras[$pneu->id] ?? []) + ['problemas' => $medicoes[$pneu->id]['problemas']], $regras, $hoje));
                }
            });

        return $lista->concat($this->doEstoque($companyId, $regras));
    }

    /** Última inspeção, último sulco da vida atual e última pressão desde a montagem. */
    private function leituras(array $ids, Collection $montagens): array
    {
        $recapagens = PneuMovimentacao::withoutGlobalScopes()->whereIn('pneu_id', $ids)->where('tipo', 'recapagem')->whereNull('deleted_at')
            ->orderBy('data')->orderBy('id')->get(['pneu_id', 'data', 'created_at'])->keyBy('pneu_id');
        $leituras = [];
        PneuInspecao::withoutGlobalScopes()->whereIn('pneu_id', $ids)->whereNull('deleted_at')
            ->orderByDesc('data')->orderByDesc('id')->get(['id', 'pneu_id', 'data', 'sulco_mm', 'pressao_psi', 'created_at'])
            ->each(function ($i) use (&$leituras, $recapagens, $montagens) {
                $atual = &$leituras[$i->pneu_id];
                $atual['data'] ??= $i->data;
                $recapagem = $recapagens->get($i->pneu_id);
                $destaVida = ! $recapagem || $i->data->gt($recapagem->data)
                    || ($i->data->equalTo($recapagem->data) && $i->created_at >= $recapagem->created_at);
                if ($destaVida && $i->sulco_mm !== null) {
                    $atual['sulco'] ??= (float) $i->sulco_mm;
                }
                if ($i->pressao_psi !== null && ($montagem = $montagens->get($i->pneu_id)) && $i->data->gte($montagem->montado_em)) {
                    $atual['pressao'] ??= (float) $i->pressao_psi;
                }
            });

        return $leituras;
    }

    private function doPneu(Pneu $pneu, ?PneuMontagemAtiva $montagem, ?Veiculo $veiculo, array $leitura, RegrasPneus $regras, CarbonImmutable $hoje): array
    {
        $politica = $regras->politica;
        $achados = [];
        $n = fn (float $v) => number_format($v, 1, ',', '');

        if ($montagem) {
            $sulco = $leitura['sulco'] ?? null;
            if ($sulco !== null && $sulco < $politica->sulco_alerta) {
                $critico = $sulco < $politica->sulco_minimo;
                $achados['sulco'] = [$critico ? 'critico' : 'atencao', "Sulco de {$n($sulco)} mm, abaixo ".($critico
                    ? "do mínimo de {$n($politica->sulco_minimo)} mm" : "do alerta de {$n($politica->sulco_alerta)} mm")];
            }

            $pressao = $leitura['pressao'] ?? null;
            [$min, $max] = $regras->pressao($pneu->medida, $veiculo?->config_pneus, $montagem->posicao);
            if ($pressao !== null && $min !== null && $pressao < $min) {
                // 20% abaixo do recomendado já é tratado como pneu murcho.
                $achados['pressao'] = [$pressao < $min * 0.8 ? 'critico' : 'atencao', "Pressão de {$n($pressao)} psi, abaixo do mínimo de {$min} psi"];
            } elseif ($pressao !== null && $max !== null && $pressao > $max) {
                $achados['pressao'] = ['atencao', "Pressão de {$n($pressao)} psi, acima do máximo de {$max} psi"];
            }

            $ultima = isset($leitura['data']) ? CarbonImmutable::parse($leitura['data']->toDateString(), 'America/Sao_Paulo') : null;
            if (! $ultima) {
                $montado = CarbonImmutable::parse($montagem->montado_em->toDateString(), 'America/Sao_Paulo');
                $achados['sem_inspecao'] = [$montado->addDays($politica->inspecao_dias)->lt($hoje) ? 'atencao' : 'informativo',
                    "Nunca inspecionado; montado em {$montado->format('d/m/Y')}"];
            } elseif ($ultima->addDays($politica->inspecao_dias)->lt($hoje)) {
                $achados['inspecao_vencida'] = ['atencao', "Última inspeção em {$ultima->format('d/m/Y')}; o prazo é de {$politica->inspecao_dias} dias"];
            }
        }

        $dot = LeitorDot::ler($pneu->dot, $hoje);
        if ($dot['data']) {
            $limite = $dot['data']->addYearsNoOverflow($politica->dot_anos);
            $fabricado = "Fabricado em {$dot['data']->format('m/Y')}";
            if ($limite->lte($hoje)) {
                $achados['dot_vencido'] = [$montagem ? 'critico' : 'atencao', "{$fabricado}; passou do limite de {$politica->dot_anos} anos em {$limite->format('m/Y')}"];
            } elseif ($limite->subMonthsNoOverflow($politica->dot_aviso_meses)->lte($hoje)) {
                $achados['dot_proximo'] = ['atencao', "{$fabricado}; chega ao limite de {$politica->dot_anos} anos em {$limite->format('m/Y')}"];
            }
        } elseif ($dot['motivo'] === 'ausente') {
            $achados['dot_ausente'] = ['informativo', 'Sem o código DOT, não dá para saber a idade do pneu'];
        } else {
            $achados['dot_invalido'] = ['informativo', 'DOT "'.mb_substr((string) $pneu->dot, 0, 20)."\" não pôde ser lido: {$dot['motivo']}"];
        }

        $limite = $regras->limiteVidas($pneu->medida);
        if ($limite !== null && $pneu->vida_atual >= $limite) {
            $achados['limite_vidas'] = $pneu->situacao === 'recapadora'
                ? ['atencao', "Está na recapadora, mas já tem {$pneu->vida_atual} de {$limite} recapagens permitidas"]
                : ['informativo', "Última vida: {$pneu->vida_atual} de {$limite} recapagens permitidas"];
        }

        // Sem medição no veículo não vira alerta por pneu: aparece uma vez, no painel. Rodar em km e horas não é erro.
        $medicao = array_values(array_filter($leitura['problemas'], fn ($p) => ! in_array($p['tipo'], ['veiculo_sem_medicao', 'misto'], true)));
        if ($medicao) {
            $mais = count($medicao) > 1 ? ' (e mais '.(count($medicao) - 1).')' : '';
            $achados['medicao'] = ['atencao', mb_substr($medicao[0]['mensagem'], 0, 240).$mais];
        }

        return array_map(fn ($tipo, $a) => [
            'tipo' => $tipo, 'severidade' => $a[0], 'mensagem' => mb_substr($a[1], 0, 255), 'chave_aberta' => "{$pneu->company_id}:{$tipo}:{$pneu->id}",
            'pneu_id' => $pneu->id, 'veiculo_id' => $montagem?->veiculo_id, 'posicao' => $montagem?->posicao, 'medida' => $pneu->medida,
        ], array_keys($achados), $achados);
    }

    /** Pneus em estoque, prontos para montar, por medida, na empresa ou em uma filial. @return array<string, array{medida: ?string, saldo: int}> */
    public static function saldos(int $companyId, ?int $filial = null): array
    {
        $saldos = [];
        foreach (Pneu::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')->where('situacao', 'estoque')
            ->when($filial, fn ($q) => $q->where('obra_id', $filial))->groupBy('medida')->selectRaw('medida, count(*) as total')->toBase()->get() as $linha) {
            $chave = RegrasPneus::chave($linha->medida);
            $saldos[$chave] ??= ['medida' => $linha->medida, 'saldo' => 0];
            $saldos[$chave]['saldo'] += (int) $linha->total;
        }

        return $saldos;
    }

    private function doEstoque(int $companyId, RegrasPneus $regras): array
    {
        $comMinimo = array_filter($regras->medidas, fn ($r) => $r->estoque_minimo > 0);
        if (! $comMinimo) {
            return [];
        }
        $saldos = self::saldos($companyId);
        $achados = [];
        foreach ($comMinimo as $chave => $regra) {
            $saldo = $saldos[$chave]['saldo'] ?? 0;
            if ($saldo < $regra->estoque_minimo) {
                $achados[] = [
                    'tipo' => 'estoque_minimo', 'severidade' => $saldo === 0 ? 'critico' : 'atencao',
                    'mensagem' => "Saldo de {$saldo} em {$regra->medida}; o mínimo é {$regra->estoque_minimo}",
                    'chave_aberta' => "{$companyId}:estoque_minimo:{$chave}", 'pneu_id' => null, 'veiculo_id' => null, 'posicao' => null, 'medida' => $regra->medida,
                ];
            }
        }

        return $achados;
    }
}
