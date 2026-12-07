<?php

namespace App\Services\Frota;

use App\Models\Frota\Combustivel;
use Illuminate\Support\Collection;

class CalculadorEmissoesCombustivel
{
    /** Nunca troca o combustível de um abastecimento pelo padrão atual do veículo. */
    public function calcular(?int $id, ?string $nome, float $litros, \DateTimeInterface|string|null $data, ?Collection $catalogo = null): array
    {
        $catalogo ??= Combustivel::withTrashed()->get()->keyBy('id');
        $combustivel = $id ? $catalogo->get($id) : $catalogo->first(fn ($c) => mb_strtolower(trim($c->nome)) === mb_strtolower(trim((string) $nome)));
        $fracao = $combustivel?->fracaoBiogenica($data);
        if (! $combustivel || $fracao === null || $litros < 0 || ! is_finite($litros)
            || ($data === null && $combustivel->perfil_emissao)
            || ($fracao < 1 && (float) $combustivel->fator_fossil <= 0)
            || ($fracao > 0 && (float) $combustivel->fator_biogenico <= 0)) {
            return ['fossil' => null, 'biogenico' => null, 'fracao' => null, 'status' => 'pendente'];
        }

        return [
            'fossil' => $litros * $combustivel->co2FossilPorLitro($data),
            'biogenico' => $litros * $combustivel->co2BiogenicoPorLitro($data),
            'fracao' => $fracao,
            'status' => 'calculado',
        ];
    }
}
