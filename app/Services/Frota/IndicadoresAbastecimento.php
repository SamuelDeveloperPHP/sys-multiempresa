<?php

namespace App\Services\Frota;

use App\Models\Frota\Combustivel;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoAbastecimento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * O que o app de campo precisa para mostrar consumo e pegada de carbono de cada
 * abastecimento. É calculado aqui para seguir a mesma regra do painel; o app só
 * soma, inclusive sem rede.
 *
 * - leitura_anterior: a gravada no registro (km_anterior / hr_anterior). Sem
 *   ela, a leitura do abastecimento anterior do MESMO veículo, de qualquer
 *   motorista: o app só recebe os abastecimentos do próprio usuário, então
 *   sozinho não saberia onde o tanque foi cheio da última vez.
 * - co2_*: CalculadorEmissoesCombustivel (fatores do catálogo e mistura de
 *   biocombustível vigente na data do abastecimento), em kg.
 */
class IndicadoresAbastecimento
{
    public function __construct(private CalculadorEmissoesCombustivel $calculadora) {}

    /**
     * @param  Collection<int, VeiculoAbastecimento>  $abastecimentos
     * @return array<int, array> chave = id do abastecimento
     */
    public function porRegistro(Collection $abastecimentos): array
    {
        if ($abastecimentos->isEmpty()) {
            return [];
        }
        $catalogo = Combustivel::withTrashed()->get()->keyBy('id');
        $veiculoIds = $abastecimentos->pluck('veiculo_id')->filter()->unique()->values();
        // O veículo já foi conferido pela empresa antes de chegar aqui; só lê o tipo de medição.
        $porHora = Veiculo::withoutGlobalScopes()->whereIn('id', $veiculoIds)->pluck('tipo_hr', 'id')
            ->map(fn ($v) => (bool) $v);
        $anteriores = $this->leiturasAnteriores($abastecimentos, $porHora);

        $saida = [];
        foreach ($abastecimentos as $a) {
            $hr = $porHora[$a->veiculo_id] ?? false;
            $gravada = (float) ($hr ? $a->hr_anterior : $a->km_anterior);
            $saida[$a->id] = [
                'id_combustivel' => $a->id_combustivel,
                'unidade' => $hr ? 'hr' : 'km',
                'leitura_anterior' => $gravada > 0 ? $gravada : ($anteriores[$a->id] ?? null),
            ] + $this->emissao($a, $catalogo);
        }

        return $saida;
    }

    /**
     * id do abastecimento => leitura (km ou hr) do abastecimento anterior do mesmo veículo.
     *
     * Nunca lê o histórico inteiro: de cada veículo, só a janela que vai do
     * abastecimento mais antigo ao mais novo da lista (de qualquer motorista) e
     * a última leitura antes dela. As duas consultas usam o índice
     * (veiculo_id, data_abastecimento).
     */
    private function leiturasAnteriores(Collection $abastecimentos, Collection $porHora): array
    {
        $saida = [];
        $datas = $abastecimentos->filter(fn ($a) => $a->veiculo_id && $a->data_abastecimento)->groupBy('veiculo_id');

        foreach ($datas as $veiculoId => $doVeiculo) {
            $campo = ($porHora[$veiculoId] ?? false) ? 'hr_atual' : 'km_atual';
            // Mesmo formato gravado pelo Eloquent: a comparação também vale no SQLite (texto).
            $de = Carbon::parse($doVeiculo->min('data_abastecimento'))->format('Y-m-d H:i:s');
            $ate = Carbon::parse($doVeiculo->max('data_abastecimento'))->format('Y-m-d H:i:s');

            $ultima = VeiculoAbastecimento::query()
                ->where('veiculo_id', $veiculoId)
                ->where('data_abastecimento', '<', $de)
                ->where($campo, '>', 0)
                ->orderByDesc('data_abastecimento')->orderByDesc('id')
                ->value($campo);
            $ultima = $ultima !== null ? (float) $ultima : null;

            VeiculoAbastecimento::query()
                ->where('veiculo_id', $veiculoId)
                ->whereBetween('data_abastecimento', [$de, $ate])
                ->orderBy('data_abastecimento')->orderBy('id')
                ->get(['id', $campo])
                ->each(function (VeiculoAbastecimento $a) use (&$saida, &$ultima, $campo) {
                    $saida[$a->id] = $ultima;
                    if ((float) $a->{$campo} > 0) {
                        $ultima = (float) $a->{$campo};
                    }
                });
        }

        return $saida;
    }

    private function emissao(VeiculoAbastecimento $a, Collection $catalogo): array
    {
        if (! $a->id_combustivel && $this->calculadora->naoECombustivel($a->combustivel)) {
            return ['co2_fossil' => null, 'co2_biogenico' => null, 'co2_status' => 'nao_combustivel'];
        }
        $calc = $this->calculadora->calcular($a->id_combustivel, $a->combustivel, (float) $a->quantidade, $a->data_abastecimento, $catalogo);
        if ($calc['status'] !== 'calculado') {
            return ['co2_fossil' => null, 'co2_biogenico' => null, 'co2_status' => 'sem_fator'];
        }

        return [
            'co2_fossil' => round($calc['fossil'], 3),
            'co2_biogenico' => round($calc['biogenico'], 3),
            'co2_status' => 'calculado',
        ];
    }
}
