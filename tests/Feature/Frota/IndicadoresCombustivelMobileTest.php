<?php

namespace Tests\Feature\Frota;

use App\Models\Company;
use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Module;
use App\Models\ModulePermission;
use App\Models\User;
use App\Services\Frota\CalculadorEmissoesCombustivel;
use Database\Seeders\CombustivelSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Consumo e pegada de carbono no painel do app de campo.
 *
 * O app recebe só os abastecimentos do próprio motorista e soma tudo sem rede.
 * Por isso cada abastecimento já vem com a leitura do abastecimento anterior do
 * veículo (de qualquer motorista) e o CO₂ calculado pela mesma regra do painel.
 */
class IndicadoresCombustivelMobileTest extends AdminFrotaTestCase
{
    public function test_cada_abastecimento_do_app_traz_leitura_anterior_e_co2(): void
    {
        $this->seed(CombustivelSeeder::class);
        $empresa = $this->criarEmpresa();
        $motorista = $this->criarUsuario($empresa, 'motorista');
        $this->permitir($motorista, $empresa, 'frota.abastecimentos', ['list', 'create']);

        $caminhao = $this->criarVeiculo($empresa);
        $carro = $this->criarVeiculo($empresa);
        $maquina = $this->criarVeiculo($empresa, ['tipo_km' => false, 'tipo_hr' => true]);

        // Quem abasteceu antes foi outro motorista: o app dele não manda esse registro.
        $this->abastecer($empresa, $caminhao, 'outro@exemplo.test', '2026-11-20 08:00', 'Diesel S10', 50, ['km_atual' => 1000]);
        $this->abastecer($empresa, $maquina, 'outro@exemplo.test', '2026-11-20 08:00', 'Diesel S10', 80, ['hr_atual' => 200]);

        $diesel = $this->abastecer($empresa, $caminhao, $motorista->email, '2026-11-29 10:00', 'Diesel S10', 100, ['km_atual' => 1800]);
        $arla = $this->abastecer($empresa, $caminhao, $motorista->email, '2026-11-29 10:05', 'Arla 32', 20, []);
        // A leitura gravada no próprio registro vale mais que a do abastecimento anterior.
        $gasolina = $this->abastecer($empresa, $carro, $motorista->email, '2026-11-29 11:00', 'Gasolina', 40, ['km_anterior' => 100, 'km_atual' => 500]);
        $gnv = $this->abastecer($empresa, $carro, $motorista->email, '2026-11-30 09:00', 'GNV', 15, ['km_atual' => 700]);
        $horas = $this->abastecer($empresa, $maquina, $motorista->email, '2026-11-29 12:00', 'Diesel S10', 150, ['hr_atual' => 210]);

        $linhas = collect($this->comContexto($motorista, $empresa)->getJson('/api/mobile/abastecimentos')
            ->assertOk()->json('data'))->keyBy('id');

        $this->assertCount(5, $linhas, 'O app continua recebendo só os abastecimentos do próprio motorista.');

        $this->assertSame('km', $linhas[$diesel->id]['unidade']);
        $this->assertEquals(1000, $linhas[$diesel->id]['leitura_anterior']);
        $this->assertSame('calculado', $linhas[$diesel->id]['co2_status']);
        // 100 L de diesel B15: 85 L fósseis × 2,603 e 15 L biodiesel × 2,431.
        $this->assertEqualsWithDelta(221.255, $linhas[$diesel->id]['co2_fossil'], 0.001);
        $this->assertEqualsWithDelta(36.465, $linhas[$diesel->id]['co2_biogenico'], 0.001);

        $this->assertSame('nao_combustivel', $linhas[$arla->id]['co2_status']);
        $this->assertNull($linhas[$arla->id]['co2_fossil']);

        // "Gasolina" é o nome do seletor do app; o catálogo chama de "Gasolina comum" (E32 nessa data).
        $this->assertEquals(100, $linhas[$gasolina->id]['leitura_anterior']);
        $this->assertSame('calculado', $linhas[$gasolina->id]['co2_status']);
        $this->assertEqualsWithDelta(60.166, $linhas[$gasolina->id]['co2_fossil'], 0.001);

        // GNV não tem fator no catálogo: não inventa número.
        $this->assertSame('sem_fator', $linhas[$gnv->id]['co2_status']);
        $this->assertNull($linhas[$gnv->id]['co2_fossil']);
        $this->assertEquals(500, $linhas[$gnv->id]['leitura_anterior']);

        $this->assertSame('hr', $linhas[$horas->id]['unidade']);
        $this->assertEquals(200, $linhas[$horas->id]['leitura_anterior']);

        // A lista por veículo traz os mesmos campos.
        $this->comContexto($motorista, $empresa)->getJson("/api/mobile/veiculos/{$caminhao->id}/abastecimentos")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.id', $diesel->id)
            ->assertJsonPath('data.1.leitura_anterior', 1000);
    }

    public function test_abastecimento_enviado_pelo_app_volta_com_co2_e_leitura_anterior(): void
    {
        $this->seed(CombustivelSeeder::class);
        $empresa = $this->criarEmpresa();
        $motorista = $this->criarUsuario($empresa, 'motorista');
        $this->permitir($motorista, $empresa, 'frota.abastecimentos', ['list', 'create']);
        $caminhao = $this->criarVeiculo($empresa);
        $this->abastecer($empresa, $caminhao, 'outro@exemplo.test', '2026-11-20 08:00', 'Diesel S10', 50, ['km_atual' => 1000]);

        $this->comContexto($motorista, $empresa)->postJson('/api/mobile/abastecimentos', [
            'client_uuid' => (string) Str::uuid(),
            'veiculo_id' => $caminhao->id,
            'data' => '2026-11-29 10:00:00',
            'combustivel' => 'Diesel S10',
            'quantidade' => 100,
            'valor_do_litro' => 6,
            'valor_total' => 600,
            'km_atual' => 1800,
        ])->assertCreated()
            ->assertJsonPath('data.unidade', 'km')
            ->assertJsonPath('data.leitura_anterior', 1000)
            ->assertJsonPath('data.co2_status', 'calculado')
            ->assertJsonPath('data.co2_fossil', 221.255);
    }

    public function test_so_os_nomes_fixos_do_app_sao_traduzidos_para_o_catalogo(): void
    {
        $this->seed(CombustivelSeeder::class);
        $calc = app(CalculadorEmissoesCombustivel::class);

        $this->assertEqualsWithDelta(150.416, $calc->calcular(null, 'Gasolina', 100, '2026-11-29')['fossil'], 0.000001);
        $this->assertEqualsWithDelta(150.416, $calc->calcular(null, ' gasolina comum ', 100, '2026-11-29')['fossil'], 0.000001);
        $this->assertSame(0.0, (float) $calc->calcular(null, 'Etanol', 100, '2026-11-29')['fossil']);
        $this->assertEqualsWithDelta(145.7, $calc->calcular(null, 'Etanol', 100, '2026-11-29')['biogenico'], 0.000001);
        // Texto livre continua sem fator.
        $this->assertNull($calc->calcular(null, 'Gasolina batizada', 100, '2026-11-29')['fossil']);
        $this->assertTrue($calc->naoECombustivel('ARLA 32'));
        $this->assertFalse($calc->naoECombustivel('Diesel S10'));
    }

    public function test_leitura_anterior_nao_le_o_historico_inteiro_do_veiculo(): void
    {
        $this->seed(CombustivelSeeder::class);
        $empresa = $this->criarEmpresa();
        $motorista = $this->criarUsuario($empresa, 'motorista');
        $this->permitir($motorista, $empresa, 'frota.abastecimentos', ['list']);
        $caminhao = $this->criarVeiculo($empresa);

        // Anos de histórico de outros motoristas antes do que o app pede.
        $inicio = Carbon::parse('2024-01-01 08:00');
        for ($i = 0; $i < 60; $i++) {
            $this->abastecer($empresa, $caminhao, 'outro@exemplo.test', $inicio->copy()->addDays($i * 10)->format('Y-m-d H:i'), 'Diesel S10', 50, ['km_atual' => 100 + $i]);
        }
        // Leitura mais recente antes da janela, depois um registro sem leitura (Arla).
        $this->abastecer($empresa, $caminhao, 'outro@exemplo.test', '2026-11-20 08:00', 'Diesel S10', 50, ['km_atual' => 1000]);
        $this->abastecer($empresa, $caminhao, 'outro@exemplo.test', '2026-11-25 08:00', 'Arla 32', 20, []);

        $primeiro = $this->abastecer($empresa, $caminhao, $motorista->email, '2026-11-29 10:00', 'Diesel S10', 100, ['km_atual' => 1800]);
        // Outro motorista abasteceu entre os dois do app, no mesmo horário do primeiro (vem depois pelo id).
        $this->abastecer($empresa, $caminhao, 'outro@exemplo.test', '2026-11-29 10:00', 'Diesel S10', 30, ['km_atual' => 1850]);
        $segundo = $this->abastecer($empresa, $caminhao, $motorista->email, '2026-11-30 10:00', 'Diesel S10', 90, ['km_atual' => 2400]);

        $lidos = 0;
        Event::listen('eloquent.retrieved: '.VeiculoAbastecimento::class, function () use (&$lidos) { $lidos++; });

        $linhas = collect($this->comContexto($motorista, $empresa)->getJson('/api/mobile/abastecimentos')
            ->assertOk()->json('data'))->keyBy('id');

        $this->assertCount(2, $linhas);
        $this->assertEquals(1000, $linhas[$primeiro->id]['leitura_anterior']);
        $this->assertEquals(1850, $linhas[$segundo->id]['leitura_anterior']);
        // 2 da lista do motorista + 1 da última leitura antes da janela + 3 da janela
        // (os 2 dele e o do outro motorista). O histórico antigo tem 62 registros.
        $this->assertLessThanOrEqual(6, $lidos, 'Leu o histórico antigo do veículo inteiro.');
    }

    private function abastecer(Company $empresa, $veiculo, string $email, string $data, string $combustivel, float $litros, array $leituras): VeiculoAbastecimento
    {
        return VeiculoAbastecimento::withoutGlobalScopes()->create([
            'company_id' => $empresa->id,
            'veiculo_id' => $veiculo->id,
            'user_create' => $email,
            'data_abastecimento' => $data,
            'combustivel' => $combustivel,
            'quantidade' => $litros,
            'valor_total' => $litros * 6,
        ] + $leituras);
    }

    private function permitir(User $usuario, Company $empresa, string $slug, array $habilidades): void
    {
        $modulo = Module::where('slug', $slug)->first()
            ?? Module::create(['name' => $slug, 'slug' => $slug, 'route_name' => "slug.{$slug}", 'is_active' => true, 'show_in_menu' => false]);
        $permissao = ['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id];
        foreach (['list', 'view', 'create', 'edit', 'delete'] as $habilidade) {
            $permissao["can_{$habilidade}"] = in_array($habilidade, $habilidades, true);
        }
        ModulePermission::withoutGlobalScopes()->create($permissao);
    }
}
