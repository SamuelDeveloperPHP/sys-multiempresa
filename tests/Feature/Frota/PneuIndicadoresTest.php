<?php

namespace Tests\Feature\Frota;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\User;
use App\Services\Frota\Pneus\IndicadoresPneus;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/** Os valores esperados foram calculados à mão a partir das fórmulas de docs/pneus-indicadores.md. */
class PneuIndicadoresTest extends AdminFrotaTestCase
{
    private Company $empresa;
    private Veiculo $um;
    private Veiculo $dois;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 15:00:00');
        $this->empresa = $this->criarEmpresa('Empresa Alfa');
        CompanyContext::set($this->empresa);
        $this->um = $this->criarVeiculo($this->empresa, ['tipo_km' => true, 'tipo_hr' => false]);
        $this->dois = $this->criarVeiculo($this->empresa, ['tipo_km' => true, 'tipo_hr' => false]);
    }

    public function test_cpk_do_grupo_e_custo_somado_sobre_rodado_somado(): void
    {
        $this->rodou('A1', 1000, 10000, ['marca' => 'Marca A']); // 0,10
        $this->rodou('A2', 3000, 2000, ['marca' => ' marca  a ']); // 1,50; mesma marca com outra grafia
        $this->rodou('B1', 500, 5000, ['marca' => null]);

        $r = $this->calcular('marca');
        $a = $r['linhas']->firstWhere('grupo', 'MARCA A');
        $this->assertSame([2, 4000.0, 12000, 0.3333], [$a['pneus'], $a['custo'], $a['rodado'], $a['cpk']], 'a média dos CPKs daria 0,80');
        $this->assertSame('Não informada', $r['linhas']->firstWhere('grupo', '')['nome']);
        $this->assertEquals([['pneus' => 3, 'custo' => 4500.0, 'rodado' => 17000, 'cpk' => 0.2647, 'unidade' => 'km']], $r['totais']);
    }

    public function test_custo_e_dividido_entre_veiculos_pelo_rodado_e_entre_vidas_pelos_eventos(): void
    {
        $pneu = $this->pneu('A1', ['valor_compra' => 2000, 'vida_atual' => 1, 'situacao' => 'estoque']);
        $this->evento($pneu, 'montagem', '2026-01-01', $this->um, 0);
        $this->evento($pneu, 'desmontagem', '2026-02-01', $this->um, 6000);
        $this->evento($pneu, 'conserto', '2026-02-02', valor: 100);
        $this->evento($pneu, 'recapagem', '2026-02-03', valor: 900, vida: 1);
        $this->evento($pneu, 'montagem', '2026-02-04', $this->dois, 500);
        $this->evento($pneu, 'desmontagem', '2026-03-01', $this->dois, 4500);

        $veiculos = $this->calcular('veiculo')['linhas']->keyBy('grupo');
        $this->assertSame([1800.0, 6000], [$veiculos[$this->um->id]['custo'], $veiculos[$this->um->id]['rodado']]);
        $this->assertSame([1200.0, 4000], [$veiculos[$this->dois->id]['custo'], $veiculos[$this->dois->id]['rodado']]);

        $r = $this->calcular('vida');
        $vidas = $r['linhas']->keyBy('grupo');
        $this->assertSame(['Novo', 2100.0, 6000, 0.35, 1, 6000], array_values(array_intersect_key($vidas[0], array_flip(['nome', 'custo', 'rodado', 'cpk', 'encerradas', 'rendimento']))));
        // A vida em curso tem CPK, mas o rendimento só conta as que terminaram.
        $this->assertSame(['1ª vida', 900.0, 4000, 0.225, 0, null], array_values(array_intersect_key($vidas[1], array_flip(['nome', 'custo', 'rodado', 'cpk', 'encerradas', 'rendimento']))));
        $this->assertSame([1, 3000.0, 10000], [$r['totais'][0]['pneus'], $r['totais'][0]['custo'], $r['totais'][0]['rodado']]);
    }

    public function test_pneu_sem_dado_confiavel_fica_fora_com_o_motivo(): void
    {
        $this->rodou('OK', 1000, 1000);
        $this->pneu('PARADO', ['valor_compra' => 1000]);
        $this->rodou('SEMCUSTO', null, 1000);
        $recapado = $this->rodou('RECAP', 1000, 1000);
        $this->evento($recapado, 'recapagem', '2026-04-01', vida: 1);
        $errado = $this->pneu('ERRADO', ['valor_compra' => 1000]);
        $this->evento($errado, 'montagem', '2026-01-01', $this->um, 5000);
        $this->evento($errado, 'desmontagem', '2026-02-01', $this->um, 100);
        $misto = $this->rodou('MISTO', 1000, 1000);
        $this->evento($misto, 'montagem', '2026-03-01', $this->um, 10, unidade: 'hr');
        $this->evento($misto, 'desmontagem', '2026-04-01', $this->um, 20, unidade: 'hr');

        $r = $this->calcular('pneu');
        $this->assertSame(['OK'], $r['linhas']->pluck('nome')->all());
        $this->assertEquals(['total' => 6, 'na_conta' => 1, 'fora' => ['sem_rodagem' => 1, 'medicao' => 1, 'custo' => 2, 'misto' => 1]], $r['base']);
    }

    public function test_km_e_horas_tem_totais_separados(): void
    {
        $this->rodou('K', 1000, 10000, ['marca' => 'X']);
        $h = $this->pneu('H', ['valor_compra' => 500, 'marca' => 'X']);
        $this->evento($h, 'montagem', '2026-01-01', $this->um, 0, unidade: 'hr');
        $this->evento($h, 'desmontagem', '2026-02-01', $this->um, 250, unidade: 'hr');

        $r = $this->calcular('marca');
        $this->assertCount(2, $r['linhas']);
        $this->assertSame([['km', 0.1], ['hr', 2.0]], array_map(fn ($t) => [$t['unidade'], $t['cpk']], $r['totais']));
    }

    public function test_periodo_conta_servicos_e_taxa_de_sucateamento_com_as_datas_inclusas(): void
    {
        $a = $this->pneu('A', ['data_compra' => '2025-01-01']);
        $this->evento($a, 'recapagem', '2026-06-01', valor: 600, vida: 1);
        $this->evento($a, 'recapagem', '2026-06-30', valor: 800, vida: 2);
        $this->evento($a, 'recapagem', '2026-07-01', valor: 5000, vida: 3); // fora
        $b = $this->pneu('B', ['data_compra' => '2025-01-01', 'situacao' => 'sucata']);
        $this->evento($b, 'sucateamento', '2026-06-30');
        $c = $this->pneu('C', ['data_compra' => '2025-01-01', 'situacao' => 'sucata']);
        $this->evento($c, 'sucateamento', '2026-05-31'); // saiu antes
        $d = $this->pneu('D', ['data_compra' => '2025-01-01', 'situacao' => 'sucata']);
        $this->evento($d, 'sucateamento', '2026-07-01'); // ainda em serviço no período
        $this->evento($d, 'recapagem', '2026-06-10', vida: 1); // sem valor
        $this->pneu('E', ['data_compra' => '2026-07-01']); // entrou depois

        $p = app(IndicadoresPneus::class)->calcular($this->empresa->id, ['agrupar' => 'marca', 'de' => '2026-06-01', 'ate' => '2026-06-30'])['periodo'];
        $this->assertSame(['quantidade' => 3, 'sem_valor' => 1, 'total' => 1400.0, 'medio' => 700.0], $p['recapagens']);
        $this->assertSame([1, 3, 33.3], [$p['sucateados'], $p['em_servico'], $p['taxa_sucateamento']]);
        $this->assertNull($p['consertos']['medio']);
    }

    public function test_planilha_reproduz_a_tela_com_os_mesmos_filtros(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->rodou("P{$i}", 1000 + $i, 1000 * $i, ['marca' => $i % 2 ? 'Ímpar' : 'Par']);
        }
        $this->rodou('=1+1', 700, 700, ['marca' => 'Par']);
        $beta = $this->criarEmpresa('Empresa Beta');
        $this->rodou('BETA', 9999, 1, ['marca' => 'Par', 'company_id' => $beta->id]);

        $this->comContexto($this->usuario(['list', 'view']), $this->empresa);
        $filtros = ['agrupar' => 'pneu', 'marca' => 'par', 'ordenar' => 'custo', 'direcao' => 'asc'];
        $tela = $this->props($filtros);
        $this->assertSame(31, $tela['linhas']['total']);

        $csv = $this->get(route('admin.frota.pneus.indicadores.exportar', $filtros))->assertOk()->assertDownload('pneus-por-pneu-2026-12-26.csv')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $linhas = array_map(fn ($l) => str_getcsv($l, ';', '"', ''), explode("\n", trim(substr($csv, 3))));
        $n = fn ($v, $casas) => number_format($v, $casas, ',', '');
        $this->assertSame("'=1+1", $linhas[1][0], 'texto não pode virar fórmula');
        foreach ($tela['linhas']['data'] as $i => $l) {
            $this->assertSame([ltrim($l['nome'], '='), (string) $l['pneus'], $n($l['custo'], 2), (string) $l['rodado'], 'km', $n($l['cpk'], 4)], [ltrim($linhas[$i + 1][0], "'="), ...array_slice($linhas[$i + 1], 1)]);
        }
        $t = $tela['totais'][0];
        $this->assertSame(['Total', '31', $n($t['custo'], 2), (string) $t['rodado'], 'km', $n($t['cpk'], 4)], $linhas[32]);
        $this->assertContains(['Marca', 'par'], $linhas);
        $this->assertStringNotContainsString('BETA', $csv);

        // Todas as linhas, e não só a primeira página.
        $this->assertCount(50, $this->props(['agrupar' => 'pneu'])['linhas']['data']);
        $tudo = $this->get(route('admin.frota.pneus.indicadores.exportar', ['agrupar' => 'pneu']))->streamedContent();
        $this->assertStringContainsString("\nTotal;61;", $tudo);
    }

    public function test_filtros_invalidos_e_falta_de_permissao(): void
    {
        $this->comContexto($this->criarUsuario($this->empresa), $this->empresa);
        $this->get(route('admin.frota.pneus.indicadores.index'))->assertForbidden();
        $this->comContexto($this->usuario(['list']), $this->empresa);
        $this->get(route('admin.frota.pneus.indicadores.index'))->assertOk();
        $this->get(route('admin.frota.pneus.indicadores.exportar'))->assertForbidden();
        $this->get(route('admin.frota.pneus.indicadores.index', ['de' => '2026-02-01', 'ate' => '2026-01-01']))->assertSessionHasErrors('ate');
        $this->get(route('admin.frota.pneus.indicadores.index', ['agrupar' => 'senha']))->assertSessionHasErrors('agrupar');
        $this->assertSame(['2025-12-27', '2026-12-26'], [$this->props([])['filtros']['de'], $this->props([])['filtros']['ate']]);
        $this->assertSame('2024-02-29', $this->props(['ate' => '2024-02-29'])['filtros']['ate']);
    }

    public function test_numero_de_consultas_nao_cresce_com_os_pneus(): void
    {
        $this->comContexto($this->usuario(['list', 'view']), $this->empresa);
        $contar = fn () => array_map(function ($grupo) {
            $this->props(['agrupar' => $grupo]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->props(['agrupar' => $grupo]);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        }, array_keys(IndicadoresPneus::GRUPOS));
        $this->rodou('P0', 1000, 1000);
        $um = $contar();
        for ($i = 1; $i < 20; $i++) {
            $this->rodou("P{$i}", 1000, 1000);
        }
        $this->assertSame($um, $contar());
    }

    private function calcular(string $agrupar): array
    {
        return app(IndicadoresPneus::class)->calcular($this->empresa->id, ['agrupar' => $agrupar, 'de' => '2026-01-01', 'ate' => '2026-12-26']);
    }

    private function props(array $filtros): array
    {
        $dados = [];
        $this->get(route('admin.frota.pneus.indicadores.index', $filtros))->assertOk()->assertInertia(function (AssertableInertia $p) use (&$dados) {
            $dados = $p->component('Admin/Frota/Pneus/Indicadores')->toArray()['props'];
        });

        return $dados;
    }

    private function usuario(array $habilidades): User
    {
        $usuario = $this->criarUsuario($this->empresa);
        $modulo = Module::firstOrCreate(['slug' => 'frota.pneus'], ['name' => 'Pneus', 'route_name' => 'admin.frota.pneus.index', 'is_active' => true]);
        $usuario->modulePermissions()->create(['company_id' => $this->empresa->id, 'module_id' => $modulo->id] + collect($habilidades)->mapWithKeys(fn ($h) => ["can_$h" => true])->all());

        return $usuario;
    }

    private function pneu(string $numero, array $extra = []): Pneu
    {
        return Pneu::create($extra + ['company_id' => $this->empresa->id, 'numero_fogo' => $numero, 'medida' => '275/80 R22.5', 'situacao' => 'estoque', 'vida_atual' => 0]);
    }

    private function rodou(string $numero, ?float $custo, int $km, array $extra = []): Pneu
    {
        $pneu = $this->pneu($numero, $extra + ['valor_compra' => $custo]);
        $this->evento($pneu, 'montagem', '2026-01-01', $this->um, 0);
        $this->evento($pneu, 'desmontagem', '2026-02-01', $this->um, $km);

        return $pneu;
    }

    private function evento(Pneu $pneu, string $tipo, string $data, ?Veiculo $veiculo = null, ?int $medicao = null, ?float $valor = null, ?int $vida = null, string $unidade = 'km'): void
    {
        PneuMovimentacao::create(['company_id' => $pneu->company_id, 'pneu_id' => $pneu->id, 'tipo' => $tipo, 'data' => $data, 'veiculo_id' => $veiculo?->id,
            'medicao' => $medicao, 'medicao_tipo' => $medicao === null ? null : $unidade, 'valor' => $valor, 'vida_resultante' => $vida]);
    }
}
