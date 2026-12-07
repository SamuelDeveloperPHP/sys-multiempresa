<?php

namespace App\Services\Frota;

use App\Models\Frota\VeiculoLocacao;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

class RomaneioPayload
{
    public function make(array $input): array
    {
        $decimal = ['required', 'regex:/^\d{1,7}(?:\.\d{1,3})?$/'];
        $data = Validator::make($input, [
            'movimentacao_id' => 'required|integer', 'motorista_user_id' => 'required|integer',
            'destinatario' => 'required|string|max:180', 'referencia' => 'nullable|string|max:120',
            'itens' => 'required|array|min:1|max:200', 'itens.*' => 'array:descricao,quantidade,unidade,volumes,peso_kg',
            'itens.*.descricao' => 'required|string|max:250', 'itens.*.quantidade' => $decimal,
            'itens.*.unidade' => 'required|in:UN,CX,KG,L,M3,PAL', 'itens.*.volumes' => 'required|integer|min:0|max:1000000', 'itens.*.peso_kg' => $decimal,
        ])->validate();
        $data['movimentacao_id'] = (int)$data['movimentacao_id'];
        $data['motorista_user_id'] = (int)$data['motorista_user_id'];
        $movement = VeiculoLocacao::with('veiculo')->findOrFail($data['movimentacao_id']);
        app(RomaneioAccess::class)->branches(auth()->user(), $movement);
        $driver = User::findOrFail($data['motorista_user_id']);
        abort_unless(app(RomaneioAccess::class)->driver($driver, $movement), 422, 'O motorista deve ter usuário ativo vinculado ao condutor da movimentação.');
        $weight = 0; $volumes = 0;
        foreach ($data['itens'] as &$item) {
            if ($this->scaled($item['quantidade']) <= 0) throw \Illuminate\Validation\ValidationException::withMessages(['itens' => 'As quantidades precisam ser maiores que zero.']);
            $item['quantidade'] = $this->format($this->scaled($item['quantidade']));
            $grams = $this->scaled($item['peso_kg']); $item['peso_kg'] = $this->format($grams);
            $weight += $grams; $volumes += (int)$item['volumes'];
        }
        unset($item);
        return $data + [
            'veiculo' => $movement->veiculo->only(['id', 'prefixo', 'placa', 'marca', 'modelo']),
            'motorista_nome' => $driver->name, 'funcionario_id' => $movement->id_funcionario ?: $movement->id_funcionario_destino,
            'origem_endereco' => $movement->origem_endereco, 'destino_endereco' => $movement->destino_endereco,
            'peso_total_kg' => $this->format($weight), 'volumes_total' => $volumes,
        ];
    }
    private function scaled(string $value): int { [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, ''); return (int)$whole * 1000 + (int)str_pad($fraction, 3, '0'); }
    private function format(int $value): string { return intdiv($value, 1000).'.'.str_pad((string)($value % 1000), 3, '0', STR_PAD_LEFT); }
}
