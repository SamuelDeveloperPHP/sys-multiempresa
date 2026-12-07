<?php

namespace App\Services\Frota;

use App\Models\Frota\Combustivel;
use App\Models\Frota\Veiculo;

class PrepararAbastecimento
{
    public function dados(array $data, Veiculo $veiculo): array
    {
        $id = $data['id_combustivel'] ?? null;
        // Padrão do veículo é sugestão para lançamento novo; nunca substitui
        // um combustível diferente explicitamente informado pelo operador.
        if (! $id && empty($data['combustivel'])) {
            $id = $veiculo->id_combustivel_padrao;
        }
        $fuel = $id ? Combustivel::findOrFail($id) : Combustivel::where('nome', trim((string) ($data['combustivel'] ?? '')))->first();
        if ($fuel) {
            $data['id_combustivel'] = $fuel->id;
            $data['combustivel'] = $fuel->nome;
        }
        $litros = round((float) $data['quantidade'], 2);
        $preco = round((float) ($data['valor_do_litro'] ?? ($litros > 0 ? (float) ($data['valor_total'] ?? 0) / $litros : 0)), 4);
        $data['quantidade'] = $litros;
        $data['valor_do_litro'] = $preco;
        $data['valor_total'] = round($litros * $preco, 2);

        return $data;
    }
}
