<?php

namespace App\Services\Frota\Pneus;

use App\Models\Frota\Pneu;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\Veiculo;
use App\Services\Frota\CalculadorCpkPneu;
use Illuminate\Support\Collection;

/**
 * Indicadores gerenciais de pneus. As fórmulas estão em docs/pneus-indicadores.md.
 *
 * O CPK de um grupo é Σ custo ÷ Σ rodado, nunca a média dos CPKs. Só entra pneu
 * com rodado, custo e medições completos; os outros são contados em "fora", com o motivo.
 */
class IndicadoresPneus
{
    public const GRUPOS = ['marca' => 'Marca', 'medida' => 'Medida', 'veiculo' => 'Veículo', 'vida' => 'Vida', 'pneu' => 'Pneu'];

    public const MOTIVOS = [
        'sem_rodagem' => 'ainda sem rodagem', 'medicao' => 'com medição incompleta', 'custo' => 'sem valor de compra ou de recapagem', 'misto' => 'usados em km e em horas',
    ];

    public function __construct(private readonly CalculadorCpkPneu $calculador) {}

    /**
     * Com a filial, só os pneus que são dela hoje, com o custo e a rodagem da vida toda.
     *
     * @param  array{agrupar: string, marca?: ?string, medida?: ?string, situacao?: ?string, de: string, ate: string}  $filtros
     * @return array{linhas: Collection, totais: array, base: array, periodo: array}
     */
    public function calcular(int $companyId, array $filtros, ?int $filial = null): array
    {
        $pneus = $this->pneus($companyId, $filtros, $filial);
        $eventos = $this->eventos($companyId, $pneus);
        $semValor = $eventos->where('tipo', 'recapagem')->filter(fn ($e) => ! ($e->valor > 0))->pluck('pneu_id')->flip();

        $fora = array_fill_keys(array_keys(self::MOTIVOS), 0);
        $partes = []; // pedaços de custo e rodado, já com o grupo a que pertencem
        $pneus->chunk(500)->each(function (Collection $lote) use (&$fora, &$partes, $filtros, $semValor) {
            foreach ($this->calculador->emLote($lote) as $id => $c) {
                $pneu = $lote[$id];
                if ($motivo = $this->motivoFora($pneu, $c, $semValor->has($id))) {
                    $fora[$motivo]++;
                } else {
                    array_push($partes, ...$this->partes($pneu, $c, $filtros['agrupar']));
                }
            }
        });

        $linhas = $this->agrupar($companyId, $partes, $filtros['agrupar'], $pneus, $filial);

        return [
            'linhas' => $linhas,
            // Somado dos pedaços, e não das linhas arredondadas.
            'totais' => collect($partes)->groupBy('unidade')->map(fn ($p, $unidade) => $this->resumo($p) + ['unidade' => $unidade])->sortKeysDesc()->values()->all(),
            'base'   => ['total' => $pneus->count(), 'na_conta' => $pneus->count() - array_sum($fora), 'fora' => array_filter($fora)],
            'periodo' => $this->periodo($pneus, $eventos, $filtros['de'], $filtros['ate']),
        ];
    }

    /** @return array{marcas: array, medidas: array} opções dos filtros, sem repetir grafias */
    public function opcoes(int $companyId, ?int $filial = null): array
    {
        $linhas = Pneu::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')
            ->when($filial, fn ($q) => $q->where('obra_id', $filial))->distinct()->toBase()->get(['marca', 'medida']);
        $unicos = fn ($campo, $chave) => $linhas->pluck($campo)->filter()->unique($chave)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return ['marcas' => $unicos('marca', self::marca(...)), 'medidas' => $unicos('medida', RegrasPneus::chave(...))];
    }

    private static function marca(?string $marca): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $marca)));
    }

    private function pneus(int $companyId, array $f, ?int $filial): Collection
    {
        return Pneu::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')
            ->when($filial, fn ($q) => $q->where('obra_id', $filial))
            ->when(($f['situacao'] ?? null) === 'sucata', fn ($q) => $q->where('situacao', 'sucata'))
            ->when(($f['situacao'] ?? null) === 'ativos', fn ($q) => $q->where('situacao', '!=', 'sucata'))
            ->orderBy('id')->get(['id', 'company_id', 'numero_fogo', 'marca', 'medida', 'vida_atual', 'valor_compra', 'data_compra', 'situacao', 'created_at'])
            ->when($f['marca'] ?? null, fn ($c, $m) => $c->filter(fn ($p) => self::marca($p->marca) === self::marca($m)))
            ->when($f['medida'] ?? null, fn ($c, $m) => $c->filter(fn ($p) => RegrasPneus::chave($p->medida) === RegrasPneus::chave($m)))
            ->keyBy('id');
    }

    private function eventos(int $companyId, Collection $pneus): Collection
    {
        return PneuMovimentacao::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')
            ->whereIn('tipo', ['recapagem', 'conserto', 'sucateamento'])->orderBy('data')->orderBy('id')
            ->toBase()->get(['pneu_id', 'tipo', 'data', 'valor'])
            ->filter(fn ($e) => $pneus->has($e->pneu_id))->each(fn ($e) => $e->data = substr((string) $e->data, 0, 10))->values();
    }

    private function motivoFora(Pneu $pneu, array $c, bool $recapagemSemValor): ?string
    {
        return match (true) {
            $c['parcial'] => 'medicao',
            $c['rodado_por_unidade']['km'] > 0 && $c['rodado_por_unidade']['hr'] > 0 => 'misto',
            $c['rodado'] === 0 => 'sem_rodagem',
            ! ($c['custo_compra'] > 0) || $recapagemSemValor => 'custo',
            default => null,
        };
    }

    private function partes(Pneu $pneu, array $c, string $agrupar): array
    {
        $parte = fn ($grupo, float $custo, int $rodado, ?bool $encerrada = null) => [
            'grupo' => $grupo, 'pneu_id' => $pneu->id, 'unidade' => $c['unidade'], 'custo' => $custo, 'rodado' => $rodado, 'encerrada' => $encerrada,
        ];
        if ($agrupar === 'veiculo' || $agrupar === 'vida') {
            $campo = $agrupar === 'veiculo' ? 'veiculo_id' : 'vida';
            $rodado = [];
            foreach ($c['trechos'] as $t) {
                if ($t['rodado'] > 0) { // vida que ainda não rodou (recapado e em estoque) fica de fora, com o custo dela
                    $rodado[(int) $t[$campo]] = ($rodado[(int) $t[$campo]] ?? 0) + $t['rodado'];
                }
            }
            $partes = [];
            foreach ($rodado as $grupo => $total) {
                $partes[] = $agrupar === 'veiculo'
                    // O custo do pneu é dividido entre os veículos na proporção do que rodou em cada um.
                    ? $parte($grupo, $c['custo_total'] * $total / $c['rodado'], $total)
                    : $parte($grupo, $c['custo_por_vida'][$grupo] ?? 0.0, $total, in_array($grupo, $c['vidas_encerradas'], true));
            }

            return $partes;
        }

        return [$parte(match ($agrupar) {
            'marca' => self::marca($pneu->marca), 'medida' => (string) RegrasPneus::chave($pneu->medida), default => $pneu->id,
        }, $c['custo_total'], $c['rodado'])];
    }

    private function resumo(Collection $partes): array
    {
        $custo = $partes->sum('custo');
        $rodado = $partes->sum('rodado');

        return ['pneus' => $partes->pluck('pneu_id')->unique()->count(), 'custo' => round($custo, 2), 'rodado' => $rodado, 'cpk' => $rodado > 0 ? round($custo / $rodado, 4) : null];
    }

    private function agrupar(int $companyId, array $partes, string $agrupar, Collection $pneus, ?int $filial): Collection
    {
        $partes = collect($partes);
        if ($filial && $agrupar === 'veiculo') {
            // O pneu pode ter rodado em veículos de fora: ficam em uma linha só (grupo 0), sem o nome deles.
            $daFilial = Veiculo::withoutGlobalScopes()->where('company_id', $companyId)->where('obra_id', $filial)->pluck('id')->flip();
            $partes = $partes->map(fn ($p) => $daFilial->has($p['grupo']) ? $p : ['grupo' => 0] + $p);
        }
        $nomes = match ($agrupar) {
            'veiculo' => Veiculo::withoutGlobalScopes()->where('company_id', $companyId)->whereKey($partes->pluck('grupo')->unique())->pluck('prefixo', 'id')
                ->put(0, 'Veículos fora desta filial'),
            'marca'   => $pneus->mapWithKeys(fn ($p) => [self::marca($p->marca) => trim((string) $p->marca)]),
            'medida'  => $pneus->mapWithKeys(fn ($p) => [(string) RegrasPneus::chave($p->medida) => $p->medida]),
            'vida'    => $partes->pluck('grupo')->unique()->mapWithKeys(fn ($v) => [$v => $v > 0 ? "{$v}ª vida" : 'Novo']),
            default   => $pneus->pluck('numero_fogo', 'id'),
        };

        return $partes->groupBy(fn ($p) => "{$p['unidade']}|{$p['grupo']}")->map(function (Collection $p) use ($nomes, $agrupar) {
            $grupo = $p[0]['grupo'];
            $encerradas = $p->where('encerrada', true);

            return [
                'grupo' => $grupo, 'nome' => ($nomes[$grupo] ?? '') !== '' ? $nomes[$grupo] : ($agrupar === 'veiculo' ? 'Veículo removido' : 'Não informada'), 'unidade' => $p[0]['unidade'],
            ] + $this->resumo($p) + ($agrupar === 'vida' ? [
                'encerradas' => $encerradas->count(), 'rendimento' => $encerradas->isEmpty() ? null : (int) round($encerradas->avg('rodado')),
            ] : []);
        })->values();
    }

    /** Recapagens, consertos e sucateamentos entre duas datas, inclusive. */
    private function periodo(Collection $pneus, Collection $eventos, string $de, string $ate): array
    {
        $sucateado = $eventos->where('tipo', 'sucateamento')->pluck('data', 'pneu_id');
        $primeiro = $eventos->unique('pneu_id')->pluck('data', 'pneu_id');
        $emServico = $pneus->filter(function (Pneu $p) use ($sucateado, $primeiro, $de, $ate) {
            // Entrou se qualquer uma das datas for até o fim do período. O cadastro fica por último: converter o fuso é o mais caro.
            $compra = substr((string) $p->getRawOriginal('data_compra'), 0, 10) ?: null;
            $servico = $primeiro[$p->id] ?? null;
            $entrou = ($compra && $compra <= $ate) || ($servico && $servico <= $ate)
                || ($p->created_at ? $p->created_at->timezone('America/Sao_Paulo')->toDateString() <= $ate : ! $compra && ! $servico);
            $saida = $sucateado[$p->id] ?? ($p->situacao === 'sucata' ? '0000-00-00' : null); // sucata sem data não entra

            return $entrou && ($saida === null || $saida >= $de);
        });
        $no = $eventos->whereBetween('data', [$de, $ate]);
        $custos = function (string $tipo) use ($no) {
            $com = $no->where('tipo', $tipo)->filter(fn ($e) => $e->valor > 0);

            return ['quantidade' => $no->where('tipo', $tipo)->count(), 'sem_valor' => $no->where('tipo', $tipo)->count() - $com->count(),
                'total' => round((float) $com->sum('valor'), 2), 'medio' => $com->isEmpty() ? null : round($com->sum('valor') / $com->count(), 2)];
        };
        $sucatas = $emServico->filter(fn ($p) => isset($sucateado[$p->id]) && $sucateado[$p->id] <= $ate)->count();

        return ['recapagens' => $custos('recapagem'), 'consertos' => $custos('conserto'), 'sucateados' => $sucatas, 'em_servico' => $emServico->count(),
            'taxa_sucateamento' => $emServico->isEmpty() ? null : round($sucatas / $emServico->count() * 100, 1)];
    }
}
