<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Http\Controllers\Controller;
use App\Models\Frota\Defeito;
use App\Models\Frota\Veiculo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Defeitos apontados no modelo 3D do veículo. Tudo passa pelo filtro da empresa
 * (Tenantable) e da filial (config/operational_context.php, pelo veículo).
 */
class Defeito3DController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'status'     => ['nullable', Rule::in(Defeito::STATUS)],
            'veiculo_id' => 'nullable|integer',
        ]);

        $defeitos = Defeito::query()
            ->with(['veiculo:id,prefixo,placa,modelo', 'usuario:id,name'])
            ->when($filtros['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filtros['veiculo_id'] ?? null, fn ($q, $v) => $q->where('veiculo_id', $v))
            ->latest()
            ->limit(200)
            ->get();

        return response()->json(['defeitos' => $defeitos]);
    }

    public function show(Defeito $defeito): JsonResponse
    {
        return response()->json([
            'defeito' => $defeito->load(['veiculo:id,prefixo,placa,modelo,modelo_3d_id', 'usuario:id,name', 'modelo3d:id,nome,hash']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'veiculo_id'     => 'required|integer',
            'tipo'           => 'required|string|max:80',
            'descricao'      => 'required|string|max:5000',
            'parte_nome'     => 'nullable|string|max:191',
            'componente'     => 'nullable|string|max:120',
            'ponto_modelo'   => 'nullable|array|size:3',
            'ponto_modelo.*' => 'numeric',
            'ponto_local'    => 'nullable|array|size:3',
            'ponto_local.*'  => 'numeric',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'precisao_m'     => 'nullable|numeric|min:0',
            'geo_erro'       => 'nullable|string|max:191',
            'registrado_em'  => 'nullable|date',
            'client_uuid'    => 'nullable|uuid',
        ]);

        // O filtro da empresa e da filial faz um veículo de fora dar 404.
        $veiculo = Veiculo::query()->findOrFail($dados['veiculo_id']);

        // Reenvio da fila offline do celular: devolve o que já foi gravado.
        if (! empty($dados['client_uuid'])) {
            $existente = Defeito::query()->where('client_uuid', $dados['client_uuid'])->first();
            if ($existente) {
                return response()->json(['defeito' => $existente], 200);
            }
        }

        $defeito = Defeito::create($dados + [
            'obra_id'      => $veiculo->obra_id,
            'modelo_3d_id' => $veiculo->modelo_3d_id,
            'user_id'      => Auth::id(),
            'status'       => Defeito::STATUS_ABERTO,
            'user_create'  => Auth::user()?->email,
        ]);

        return response()->json(['defeito' => $defeito], 201);
    }

    public function update(Request $request, Defeito $defeito): JsonResponse
    {
        $dados = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(Defeito::STATUS)],
            'lido'   => 'sometimes|boolean',
        ]);

        $defeito->update($dados + ['user_edit' => Auth::user()?->email]);

        return response()->json(['defeito' => $defeito->fresh()]);
    }
}
