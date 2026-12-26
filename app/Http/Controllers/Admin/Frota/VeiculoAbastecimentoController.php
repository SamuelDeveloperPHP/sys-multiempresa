<?php

namespace App\Http\Controllers\Admin\Frota;

use App\Http\Controllers\Controller;
use App\Models\Frota\Combustivel;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Funcionario;
use App\Models\Obra;
use App\Services\Frota\CalculadorEmissoesCombustivel;
use App\Services\Frota\PrepararAbastecimento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class VeiculoAbastecimentoController extends Controller
{
    /**
     * PAINEL do gerente (layout do diário): gastos e CO₂ da frota por veículo,
     * com curva ABC (os que mais gastam / mais emitem). Toda a frota com
     * abastecimento; filtros opcionais (GET): busca textual e obra (locação
     * ativa, data_fim NULL, id_obraDestino). CRUD de lançamento preservado.
     */
    public function index(Request $request): InertiaResponse
    {
        $termo = trim((string) $request->input('q', ''));
        $obraId = (int) $request->input('obra_id') ?: null;
        $ano = (int) $request->input('ano') ?: null; // período (ano); null = todos

        // Conjunto de veículos considerado (para o filtro de busca/obra).
        // Sem filtro, todos; a agregação restringe naturalmente aos com dados.
        $restringir = null; // null = sem restrição
        if ($termo !== '' || $obraId) {
            $vq = Veiculo::query();
            if ($obraId) {
                $vq->whereHas('locacoes', fn ($q) => $q->whereNull('data_fim')->where('id_obraDestino', $obraId));
            }
            if ($termo !== '') {
                $like = '%'.$termo.'%';
                $vq->where(function ($q) use ($like) {
                    $q->where('prefixo', 'like', $like)->orWhere('placa', 'like', $like)
                        ->orWhere('modelo', 'like', $like)->orWhere('marca', 'like', $like)
                        ->orWhere('veiculo', 'like', $like)->orWhere('nun_serie_chassi', 'like', $like);
                });
            }
            $restringir = $vq->pluck('id')->all();
        }

        // Agregação por (veículo, combustível): litros/gasto/CO₂ dependem do fator.
        $combById = Combustivel::withTrashed()->get()->keyBy('id');
        $baseAgg = fn () => VeiculoAbastecimento::query()->whereNotNull('veiculo_id')
            ->when($ano, fn ($q) => $q->whereYear('data_abastecimento', $ano))
            ->when($restringir !== null, fn ($q) => $q->whereIn('veiculo_id', $restringir ?: [0]));

        $agg = $baseAgg()
            ->selectRaw('veiculo_id, id_combustivel, combustivel, data_abastecimento, SUM(quantidade) litros, SUM(valor_total) gasto, COUNT(*) n')
            ->groupBy('veiculo_id', 'id_combustivel', 'combustivel', 'data_abastecimento')
            ->get();

        // Soma os intervalos de leitura declarados nos mesmos abastecimentos.
        // Não divide todos os litros pelo intervalo entre apenas a primeira e a última leitura.
        $spans = $baseAgg()
            ->selectRaw('veiculo_id, SUM(CASE WHEN km_anterior > 0 AND km_atual > km_anterior THEN km_atual - km_anterior ELSE 0 END) span_km, SUM(CASE WHEN hr_anterior > 0 AND hr_atual > hr_anterior THEN hr_atual - hr_anterior ELSE 0 END) span_hr, SUM(CASE WHEN km_anterior > 0 AND km_atual > km_anterior THEN 1 ELSE 0 END) valid_km, SUM(CASE WHEN hr_anterior > 0 AND hr_atual > hr_anterior THEN 1 ELSE 0 END) valid_hr')
            ->groupBy('veiculo_id')->get()->keyBy('veiculo_id');

        $porVeic = [];
        foreach ($agg as $r) {
            $vid = $r->veiculo_id;
            [$ff, $bb] = $this->co2Abastecimento($r->id_combustivel, $r->combustivel, (float) $r->litros, $combById, $r->data_abastecimento);
            $porVeic[$vid] ??= ['litros' => 0.0, 'gasto' => 0.0, 'n' => 0, 'co2_fossil' => 0.0, 'co2_bio' => 0.0, 'pendentes' => 0];
            $porVeic[$vid]['litros'] += (float) $r->litros;
            $porVeic[$vid]['gasto'] += (float) $r->gasto;
            $porVeic[$vid]['n'] += (int) $r->n;
            if ($ff === null) {
                $porVeic[$vid]['pendentes'] += (int) $r->n;
            }
            $porVeic[$vid]['co2_fossil'] += $ff;
            $porVeic[$vid]['co2_bio'] += $bb;
        }

        $infos = Veiculo::whereIn('id', array_keys($porVeic) ?: [0])
            ->get(['id', 'prefixo', 'placa', 'marca', 'modelo', 'veiculo', 'nun_serie_chassi', 'tipo_hr'])->keyBy('id');

        $veiculos = collect($porVeic)->map(function ($v, $id) use ($infos, $spans) {
            $inf = $infos->get($id);
            $tipoHr = (bool) ($inf?->tipo_hr);
            $co2 = round($v['co2_fossil'], 2);
            $gasto = round($v['gasto'], 2);
            $litros = $v['litros'];
            $span = $spans->get($id);
            $dist = (float) ($tipoHr ? ($spans[$id]->span_hr ?? 0) : ($spans[$id]->span_km ?? 0));

            // Eficiência só quando a distância dá um consumo plausível (senão dado ruim).
            $consumo = $consumoUn = $co2PorDist = $gastoPorDist = null;
            if ($dist > 0 && $litros > 0 && (int) ($tipoHr ? $span?->valid_hr : $span?->valid_km) === $v['n']) {
                if ($tipoHr) {
                    $lph = $litros / $dist;                 // L por hora
                    if ($lph >= 0.5 && $lph <= 300) {
                        $consumo = round($lph, 2);
                        $consumoUn = 'L/hr';
                    }
                } else {
                    $kmpl = $dist / $litros;                // km por litro
                    if ($kmpl >= 0.3 && $kmpl <= 60) {
                        $consumo = round($kmpl, 2);
                        $consumoUn = 'km/L';
                    }
                }
                if ($consumo !== null) {
                    $co2PorDist = $v['pendentes'] === 0 ? round($co2 / $dist, 3) : null;
                    $gastoPorDist = round($gasto / $dist, 2);
                }
            }

            return [
                'id' => (int) $id,
                'prefixo' => $inf?->prefixo ?? '—',
                'veiculo' => $inf?->veiculo ?: (trim(($inf?->marca ?? '').' '.($inf?->modelo ?? '')) ?: '—'),
                'placa_chassi' => $inf?->placa ?: ($inf?->nun_serie_chassi ?: '—'),
                'litros' => round($litros, 2),
                'gasto' => $gasto,
                'abastecimentos' => $v['n'],
                'co2_fossil' => $v['pendentes'] === $v['n'] ? null : $co2,
                'emissoes_pendentes' => $v['pendentes'],
                'co2_bio' => round($v['co2_bio'], 2),
                'unidade' => $tipoHr ? 'hr' : 'km',
                'distancia' => $co2PorDist !== null ? round($dist, 0) : null,
                'consumo' => $consumo,
                'consumo_unidade' => $consumoUn,
                'co2_por_dist' => $co2PorDist,   // kg CO₂ por km/hr
                'gasto_por_dist' => $gastoPorDist, // R$ por km/hr
            ];
        })->values();

        $totais = [
            'veiculos' => $veiculos->count(),
            'litros' => round($veiculos->sum('litros'), 2),
            'gasto' => round($veiculos->sum('gasto'), 2),
            'co2_fossil' => round(array_sum(array_column($porVeic, 'co2_fossil')), 2),
            'co2_bio' => round(array_sum(array_column($porVeic, 'co2_bio')), 2),
            'registros' => (int) $veiculos->sum('abastecimentos'),
            'emissoes_pendentes' => (int) $veiculos->sum('emissoes_pendentes'),
        ];

        $anos = VeiculoAbastecimento::whereNotNull('data_abastecimento')
            ->get(['data_abastecimento'])->map(fn ($a) => $a->data_abastecimento->year)->unique()->sortDesc()->values();

        return Inertia::render('Admin/Frota/Abastecimentos/Index', [
            'veiculos' => $veiculos,
            'totais' => $totais,
            'obras' => Obra::orderBy('nome_fantasia')->get(['id', 'nome_fantasia', 'code']),
            'anos' => $anos,
            'filtros' => ['q' => $termo, 'obra_id' => $obraId, 'ano' => $ano],
            'agora' => now()->format('d/m/Y H:i:s'),
        ]);
    }

    /** Valores sem arredondamento intermediário; unidade kg CO₂. */
    private function co2Abastecimento(?int $idComb, ?string $nome, float $litros, $combById, ?string $data): array
    {
        $result = app(CalculadorEmissoesCombustivel::class)->calcular($idComb, $nome, $litros, $data, $combById);

        return [$result['fossil'], $result['biogenico']];
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Admin/Frota/Abastecimentos/Form', [
            'abastecimento' => null,
            'combustiveis' => Combustivel::where('ativo', true)->orderBy('ordem')->get(),
            'veiculos' => Veiculo::orderBy('prefixo')->get(['id', 'prefixo', 'placa', 'tipo_hr', 'tipo_km', 'id_combustivel_padrao']),
            'obras' => Obra::orderBy('nome_fantasia')->get(['id', 'nome_fantasia']),
            'funcionarios' => Funcionario::orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validar($request);
        $data = app(PrepararAbastecimento::class)->dados($data, Veiculo::findOrFail($data['veiculo_id']));
        $data['id_local'] = $data['id_local'] ?? (string) Str::uuid();
        VeiculoAbastecimento::create($data);

        return redirect()->route('admin.frota.abastecimentos.index')->with('success', 'Abastecimento registrado.');
    }

    public function edit(VeiculoAbastecimento $abastecimento): InertiaResponse
    {
        return Inertia::render('Admin/Frota/Abastecimentos/Form', [
            'abastecimento' => $abastecimento,
            'combustiveis' => Combustivel::where('ativo', true)->orWhere('id', $abastecimento->id_combustivel)->orderBy('ordem')->get(),
            'veiculos' => Veiculo::orderBy('prefixo')->get(['id', 'prefixo', 'placa', 'tipo_hr', 'tipo_km', 'id_combustivel_padrao']),
            'obras' => Obra::orderBy('nome_fantasia')->get(['id', 'nome_fantasia']),
            'funcionarios' => Funcionario::orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    public function update(Request $request, VeiculoAbastecimento $abastecimento): RedirectResponse
    {
        $data = $this->validar($request);
        $data = app(PrepararAbastecimento::class)->dados($data, Veiculo::findOrFail($data['veiculo_id']));
        $data['user_edit'] = $request->user()?->email;
        $abastecimento->update($data);

        return redirect()->route('admin.frota.abastecimentos.index')->with('success', 'Abastecimento atualizado.');
    }

    public function destroy(VeiculoAbastecimento $abastecimento): RedirectResponse
    {
        $abastecimento->delete();

        return redirect()->route('admin.frota.abastecimentos.index')->with('success', 'Abastecimento removido.');
    }

    protected function validar(Request $request): array
    {
        return $request->validate([
            'veiculo_id' => 'required|exists:veiculos,id',
            'id_obra' => 'nullable|exists:obras,id',
            'id_funcionario' => 'nullable|exists:funcionarios,id',
            'data_abastecimento' => 'required|date',
            'km_anterior' => 'nullable|integer|min:0',
            'km_atual' => 'nullable|integer|min:0|gte:km_anterior',
            'hr_anterior' => 'nullable|integer|min:0',
            'hr_atual' => 'nullable|integer|min:0|gte:hr_anterior',
            'fornecedor' => 'nullable|string|max:191',
            'combustivel' => 'nullable|string|max:60',
            'id_combustivel' => 'nullable|exists:combustiveis,id',
            'tipo' => 'nullable|string|max:30',
            'quantidade' => 'required|numeric|gt:0|decimal:0,2',
            'valor_do_litro' => 'required|numeric|min:0',
            'valor_total' => 'required|numeric|min:0',
            'arquivo_app' => 'nullable|string|max:255',
        ]);
    }
}
