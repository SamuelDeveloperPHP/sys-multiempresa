<?php

namespace Tests\Feature\Frota;

use App\Models\Frota\Veiculo;
use App\Services\Frota\CalculadorDepreciacao;
use Carbon\Carbon;
use Database\Seeders\FrotaDemonstracaoSeeder;
use Database\Seeders\FuncionariosDemonstracaoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class FrotaDemonstracaoTest extends AdminFrotaTestCase
{
    public function test_complete_demo_has_consistent_histories_stock_and_repeat_execution(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->markTestSkipped('demo:popular-frota só roda no MySQL do banco local sys_engeativos, de propósito (trava contra apagar dados reais).');
        }
        Storage::fake('local');
        $company = $this->criarEmpresa();
        app(FuncionariosDemonstracaoSeeder::class)->seedForCompany($company->id);
        $other = $this->criarEmpresa('Outra empresa');
        $untouched = $this->criarVeiculo($other);
        $this->artisan('demo:popular-frota', ['--company' => $company->id])->assertSuccessful();
        $this->assertDatabaseCount('veiculos', 1);
        $this->artisan('demo:popular-frota', ['--company' => $company->id, '--execute' => true])->assertSuccessful();
        $vehicles = Veiculo::withoutGlobalScopes()->where('company_id', $company->id)->get();
        $this->assertCount(7, $vehicles);
        foreach ($vehicles as $v) {
            foreach (['veiculos_locacaos', 'veiculo_manutencaos', 'veiculo_quilometragems', 'veiculo_horimetro', 'veiculo_abastecimentos', 'veiculo_depreciacoes'] as $table) {
                $this->assertSame(3, DB::table($table)->where('veiculo_id', $v->id)->count(), $table);
            }
            foreach (['veiculo_preventivas_itens_realizadas', 'veiculo_preventivas_itens', 'veiculo_checklist_itens_servicos', 'veiculos_diario_bordo'] as $table) {
                $this->assertSame(3, DB::table($table)->where('id_veiculo', $v->id)->count(), $table);
            }
            $this->assertSame([20000, 30000, 40000], DB::table('veiculo_quilometragems')->where('veiculo_id', $v->id)->orderBy('data_quilometragem')->pluck('quilometragem_nova')->all());
            $positions = config('frota_pneus.layouts.'.$v->config_pneus.'.posicoes');
            $this->assertSame(count($positions), DB::table('pneu_montagens_ativas')->where('veiculo_id', $v->id)->count());
            foreach (['veiculos_docs_legais' => 'id_veiculo', 'veiculos_docs_tecnicos' => 'id_veiculo', 'veiculo_seguros' => 'veiculo_id', 'veiculo_ipvas' => 'veiculo_id', 'veiculo_tacografos' => 'veiculo_id'] as $table => $key) {
                $this->assertSame(1, DB::table($table)->where($key, $v->id)->count());
            }
            Storage::disk('local')->assertExists($v->imagem);
            $this->assertStringContainsString(' 08:00:00', DB::table('veiculos_diario_bordo')->where('id_veiculo', $v->id)->value('horario_inicial'));
            $calc = app(CalculadorDepreciacao::class);
            $currentValue = DB::table('veiculo_depreciacoes')->where('veiculo_id', $v->id)->where('referencia_mes', $calc->referenciaMes(now()))->value('valor_atual');
            $this->assertEquals($calc->calcular($v, Carbon::today())['valor_atual'], $currentValue);
            $doc = DB::table('veiculos_docs_legais')->where('id_veiculo', $v->id)->first();
            $this->assertStringStartsWith('%PDF-1.4', Storage::disk('local')->get($doc->arquivo));
            $this->assertSame($v->obra_id, DB::table('funcionarios')->where('id', DB::table('veiculos_locacaos')->where('veiculo_id', $v->id)->value('id_funcionario'))->value('id_obra'));
        }
        $this->assertDatabaseCount('pneus', 72);
        $this->assertDatabaseCount('pneu_inspecoes', 153);
        $this->assertSame(21, DB::table('pneus')->where('situacao', 'estoque')->count());
        $this->assertEquals(21, DB::table('estoque_saldos')->sum('quantidade'));
        foreach (DB::table('estoque_saldos')->get() as $saldo) {
            $this->assertEquals(3, $saldo->quantidade);
            $delta = DB::table('estoque_movimentacoes')->where('produto_id', $saldo->produto_id)->selectRaw("SUM(CASE WHEN tipo = 'ENTRADA' THEN quantidade ELSE -quantidade END) AS total")->value('total');
            $this->assertEquals($saldo->quantidade, $delta);
        }
        $this->assertDatabaseCount('veiculo_checklist_itens_realizados', 105);
        $this->artisan('frota:diagnosticar-integridade', ['--company' => $company->id, '--fail-on-issues' => true])->assertSuccessful();
        $result = app(FrotaDemonstracaoSeeder::class)->seedForCompany($company->id);
        $this->assertSame(0, $result['criados']);
        $this->assertDatabaseCount('veiculos', 8);
        $this->assertDatabaseHas('veiculos', ['id' => $untouched->id, 'company_id' => $other->id]);
        $this->assertDatabaseCount('estoque_movimentacoes', 14);
    }

    public function test_mock_refuses_production_and_missing_demo_branches(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('demo:popular-frota', ['--company' => 1, '--execute' => true])->assertFailed();
        $this->app['env'] = 'testing';
        $company = $this->criarEmpresa();
        $this->expectException(\RuntimeException::class);
        app(FrotaDemonstracaoSeeder::class)->seedForCompany($company->id);
    }
}
