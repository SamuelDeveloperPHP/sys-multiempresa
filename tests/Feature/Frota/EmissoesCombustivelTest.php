<?php

namespace Tests\Feature\Frota;

use App\Models\Frota\Combustivel;
use App\Models\Frota\VeiculoAbastecimento;
use App\Services\Frota\CalculadorEmissoesCombustivel;
use App\Services\Frota\PrepararAbastecimento;
use Database\Seeders\CombustivelSeeder;
use Inertia\Testing\AssertableInertia as Assert;

class EmissoesCombustivelTest extends AdminFrotaTestCase
{
    public function test_factors_follow_fuel_and_date_and_separate_biogenic_carbon(): void
    {
        $this->seed(CombustivelSeeder::class);
        $calc = app(CalculadorEmissoesCombustivel::class);
        $cases = [
            ['Diesel S10', '2025-07-31', 223.858, 34.034],
            ['Diesel S10', '2025-08-01', 221.255, 36.465],
            ['Gasolina comum', '2025-07-31', 161.476, 41.202],
            ['Gasolina comum', '2025-08-01', 154.84, 45.78],
            ['Gasolina comum', '2026-08-01', 150.416, 48.832],
            ['Gasolina premium', '2026-11-29', 165.9, 38.15],
            ['Etanol hidratado', '2026-11-29', 0, 145.7],
            ['Biodiesel B100', '2026-11-29', 0, 243.1],
        ];
        foreach ($cases as [$name, $date, $fossil, $bio]) {
            $fuel = Combustivel::where('nome', $name)->firstOrFail();
            $result = $calc->calcular($fuel->id, null, 100, $date);
            $this->assertEqualsWithDelta($fossil, $result['fossil'], .000001, $name.' '.$date);
            $this->assertEqualsWithDelta($bio, $result['biogenico'], .000001);
        }
        $gas = Combustivel::where('nome', 'Gasolina comum')->firstOrFail();
        $this->assertNull($calc->calcular($gas->id, null, 100, '2027-01-28')['fossil']);
        $this->assertNull($calc->calcular(null, 'Combustível desconhecido', 100, '2026-11-29')['fossil']);
        $this->assertNull($calc->calcular(99999, 'Diesel S10', 100, '2026-11-29')['fossil']);
        $this->assertNull($calc->calcular($gas->id, null, 100, null)['fossil']);
        $this->assertNull($calc->calcular($gas->id, null, -1, '2026-11-29')['fossil']);
        $diesel = Combustivel::where('nome', 'Diesel S10')->firstOrFail();
        $diesel->delete();
        $this->assertEqualsWithDelta(221.255, $calc->calcular($diesel->id, null, 100, '2026-11-29')['fossil'], .000001);
        $manual = Combustivel::create(['nome' => 'Mistura contratada', 'fator_fossil' => 2.6, 'fator_biogenico' => 2.4, 'perc_biogenico' => .2]);
        $this->assertEqualsWithDelta(208, $calc->calcular($manual->id, null, 100, '2026-11-29')['fossil'], .000001);
    }

    public function test_vehicle_details_and_fleet_report_use_same_history_and_isolate_company(): void
    {
        $this->seed(CombustivelSeeder::class);
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company);
        $this->concederPermissao($user, $company, 'admin.frota.abastecimentos.index', ['list']);
        $this->concederPermissao($user, $company, 'admin.frota.veiculos.index', ['list', 'view']);
        $diesel = Combustivel::where('nome', 'Diesel S10')->firstOrFail();
        $gas = Combustivel::where('nome', 'Gasolina comum')->firstOrFail();
        $v = $this->criarVeiculo($company, ['id_combustivel_padrao' => $gas->id]);
        foreach (['2025-07-31' => $diesel, '2025-08-01' => $gas] as $date => $fuel) {
            VeiculoAbastecimento::create(['company_id' => $company->id, 'veiculo_id' => $v->id, 'id_combustivel' => $fuel->id, 'data_abastecimento' => $date, 'quantidade' => 100, 'valor_total' => 600, 'km_anterior' => $date === '2025-07-31' ? 1000 : 1800, 'km_atual' => $date === '2025-07-31' ? 1800 : 2600]);
        }
        $other = $this->criarEmpresa();
        $hidden = $this->criarVeiculo($other);
        VeiculoAbastecimento::create(['company_id' => $other->id, 'veiculo_id' => $hidden->id, 'id_combustivel' => $diesel->id, 'data_abastecimento' => '2026-11-29', 'quantidade' => 9999]);
        $this->comContexto($user, $company)->get(route('admin.frota.abastecimentos.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('totais.co2_fossil', 378.7)->where('totais.co2_bio', 79.81)->where('totais.emissoes_pendentes', 0)->has('veiculos', 1)->where('veiculos.0.consumo', 8)->where('veiculos.0.distancia', 1600));
        $this->get(route('admin.frota.veiculos.abastecimentos.list', $v))->assertOk()
            ->assertJsonPath('resumo.total_co2_fossil', 378.7)->assertJsonPath('resumo.total_co2_biogenico', 79.81);
    }

    public function test_fueling_total_is_calculated_on_server_and_explicit_fuel_wins(): void
    {
        $this->seed(CombustivelSeeder::class);
        $company = $this->criarEmpresa();
        $v = $this->criarVeiculo($company, ['id_combustivel_padrao' => Combustivel::where('nome', 'Diesel S10')->value('id')]);
        $gas = Combustivel::where('nome', 'Gasolina comum')->firstOrFail();
        $service = app(PrepararAbastecimento::class);
        $data = $service->dados(['id_combustivel' => $gas->id, 'quantidade' => 51.25, 'valor_do_litro' => 6.1234, 'valor_total' => 1], $v);
        $this->assertSame('Gasolina comum', $data['combustivel']);
        $this->assertEquals(313.82, $data['valor_total']);
        $this->assertSame('Diesel S10', $service->dados(['quantidade' => 10, 'valor_do_litro' => 6], $v)['combustivel']);
        $this->assertSame('Combustível não catalogado', $service->dados(['combustivel' => 'Combustível não catalogado', 'quantidade' => 10, 'valor_do_litro' => 6], $v)['combustivel']);
    }
}
