<?php

namespace Tests\Feature\Frota;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\PneuRegraMedida;
use App\Models\Frota\Veiculo;
use App\Models\User;
use App\Services\Frota\CalculadorCpkPneu;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\RegrasPneus;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

class PneuPainelTest extends AdminFrotaTestCase
{
    private Company $empresa;
    private Veiculo $veiculo;
    private PneuOperationService $operacoes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = $this->criarEmpresa('Empresa Alfa');
        CompanyContext::set($this->empresa);
        $this->veiculo = $this->criarVeiculo($this->empresa, ['config_pneus' => 'caminhao_toco', 'tipo_km' => true, 'tipo_hr' => false]);
        $this->operacoes = app(PneuOperationService::class);
    }

    public function test_cpk_soma_os_intervalos_validos_e_a_medicao_atual(): void
    {
        $pneu = $this->pneu('A1', ['valor_compra' => 2000]);
        $this->operacoes->montar($this->veiculo, $pneu->id, '1E', '2026-01-01', 1000, null);
        $this->operacoes->rodiziar($this->veiculo, $pneu->id, '1D', '2026-02-01', 3000, null);
        $this->operacoes->desmontar($this->veiculo, $pneu->id, '2026-03-01', 6000, 'recapadora', null, null);
        $this->operacoes->recapar($pneu, ['data' => '2026-03-02', 'valor' => 700], null);
        $this->operacoes->montar($this->veiculo, $pneu->id, '1E', '2026-03-03', 6000, null);
        $this->medir(10000);

        $c = $this->cpk($pneu);
        $this->assertSame([9000, 'km', 0.3, false, []], [$c['rodado'], $c['unidade'], $c['cpk'], $c['parcial'], $c['problemas']]);
    }

    public function test_medicao_que_volta_para_tras_fica_fora_e_vira_alerta_ate_ser_corrigida(): void
    {
        $pneu = $this->pneu('A1', ['valor_compra' => 1000]);
        $this->operacoes->montar($this->veiculo, $pneu->id, '1E', '2026-01-01', 1000, null);
        $this->operacoes->desmontar($this->veiculo, $pneu->id, '2026-02-01', 3000, 'estoque', null, null);
        $this->operacoes->montar($this->veiculo, $pneu->id, '1E', '2026-02-02', 3000, null);
        $this->operacoes->desmontar($this->veiculo, $pneu->id, '2026-03-01', 500, 'estoque', 'Vistoria', null);

        $c = $this->cpk($pneu);
        $this->assertSame([2000, true, 'regressiva'], [$c['rodado'], $c['parcial'], $c['problemas'][0]['tipo']]);
        $this->assertSame('Desmontagem em 01/03/2026 com 500 km, menos que os 3.000 km da montagem', $c['problemas'][0]['mensagem']);
        $alerta = PneuAlerta::where('tipo', 'medicao')->sole();
        $this->assertSame('atencao', $alerta->severidade);

        $evento = $c['problemas'][0]['movimentacao_id'];
        $leitor = $this->usuario(['list', 'view']);
        $dados = ['medicao' => 5000, 'medicao_tipo' => 'km', 'motivo' => 'Faltou um zero'];
        $this->comContexto($leitor, $this->empresa)->patch(route('admin.frota.pneus.medicao', [$pneu, $evento]), $dados)->assertForbidden();
        $editor = $this->usuario(['list', 'view', 'edit']);
        $this->comContexto($editor, $this->empresa)->patch(route('admin.frota.pneus.medicao', [$pneu, $evento]), ['motivo' => ''] + $dados)->assertSessionHasErrors('motivo');
        $this->patch(route('admin.frota.pneus.medicao', [$pneu, $evento]), $dados)->assertSessionHas('success');
        $this->patch(route('admin.frota.pneus.medicao', [$pneu, $evento]), $dados)->assertSessionHas('error', 'A medição informada é igual à registrada.');

        $this->assertSame([4000, false, []], array_values(array_intersect_key($this->cpk($pneu), array_flip(['rodado', 'parcial', 'problemas']))));
        $this->assertNotNull($alerta->refresh()->resolvido_em);
        $nota = PneuMovimentacao::find($evento)->observacao;
        $this->assertStringStartsWith("Vistoria\nMedição corrigida de 500 km para 5000 km em ", $nota);
        $this->assertStringEndsWith(": Faltou um zero", $nota);
        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'model_id' => $evento, 'user_id' => $editor->id]);
    }

    public function test_evento_de_outro_pneu_ou_de_custo_nao_pode_ser_corrigido(): void
    {
        [$a, $b] = [$this->pneu('A1'), $this->pneu('A2')];
        $this->operacoes->montar($this->veiculo, $a->id, '1E', '2026-01-01', 1000, null);
        $evento = $a->movimentacoes()->sole();
        $compra = PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $a->id, 'tipo' => 'compra', 'data' => '2026-01-01']);
        $dados = ['medicao' => 5000, 'medicao_tipo' => 'km', 'motivo' => 'Teste de recusa'];
        $this->comContexto($this->usuario(['edit']), $this->empresa);
        $this->patch(route('admin.frota.pneus.medicao', [$b, $evento->id]), $dados)->assertSessionHas('error');
        $this->patch(route('admin.frota.pneus.medicao', [$a, $compra->id]), $dados)->assertSessionHas('error');
        $this->assertSame(1000, $evento->fresh()->medicao);

        $beta = $this->criarEmpresa('Empresa Beta');
        $this->comContexto($this->usuario(['edit'], $beta), $beta)->patch(route('admin.frota.pneus.medicao', [$a->id, $evento->id]), $dados)->assertNotFound();
    }

    public function test_falta_de_medicao_unidade_trocada_e_evento_perdido_sao_explicados(): void
    {
        $semMedicao = $this->eventos('S', [['montagem', 1000, 'km'], ['desmontagem', null, 'km']]);
        $unidade = $this->eventos('U', [['montagem', 1000, 'km'], ['desmontagem', 1500, 'hr']]);
        $perdido = $this->eventos('P', [['montagem', 1000, 'km'], ['recapagem', null, null]]);
        $duplicada = $this->eventos('D', [['montagem', 1000, 'km'], ['montagem', 1200, 'km'], ['desmontagem', 1500, 'km']]);
        $sozinha = $this->eventos('Z', [['desmontagem', 1500, 'km']]);
        $rodizio = $this->eventos('R', [['montagem', 1000, 'km'], ['rodizio', 900, 'km'], ['desmontagem', 1500, 'km']]);

        $lote = app(CalculadorCpkPneu::class)->emLote(collect([$semMedicao, $unidade, $perdido, $duplicada, $sozinha, $rodizio]));
        $tipos = fn ($p) => array_column($lote[$p->id]['problemas'], 'tipo');
        $this->assertSame(['sem_medicao'], $tipos($semMedicao));
        $this->assertSame(['unidade'], $tipos($unidade));
        foreach ([$perdido, $duplicada, $sozinha] as $p) {
            $this->assertSame(['evento'], $tipos($p));
        }
        $this->assertSame([300, true], [$lote[$duplicada->id]['rodado'], $lote[$duplicada->id]['parcial']]);
        $this->assertNull($lote[$unidade->id]['cpk']);
        // Rodízio digitado errado não muda o total, mas pede conferência.
        $this->assertSame([['regressiva'], 500, false], [$tipos($rodizio), $lote[$rodizio->id]['rodado'], $lote[$rodizio->id]['parcial']]);
    }

    public function test_km_e_horas_nunca_se_somam(): void
    {
        $pneu = $this->eventos('M', [['montagem', 1000, 'km'], ['desmontagem', 3000, 'km'], ['montagem', 10, 'hr'], ['desmontagem', 110, 'hr']], ['valor_compra' => 1000]);
        $c = $this->cpk($pneu);
        $this->assertSame([['km' => 2000, 'hr' => 100], null, false], [$c['rodado_por_unidade'], $c['cpk'], $c['parcial']]);

        app(AvaliadorPneus::class)->avaliar($this->empresa->id);
        $this->assertSame(0, PneuAlerta::where('tipo', 'medicao')->count(), 'usar o pneu em km e em horas é permitido');
    }

    public function test_montado_compara_com_a_medicao_e_a_unidade_do_veiculo(): void
    {
        $pneu = $this->pneu('A1', ['valor_compra' => 900]);
        $this->operacoes->montar($this->veiculo, $pneu->id, '1E', '2026-01-01', 10000, null);
        $this->assertSame('veiculo_sem_medicao', $this->cpk($pneu)['problemas'][0]['tipo']);
        $this->assertSame(0, PneuAlerta::where('tipo', 'medicao')->count());

        $this->medir(1200);
        $this->assertSame('regressiva', $this->cpk($pneu)['problemas'][0]['tipo']);
        $this->medir(13000);
        $this->assertSame([3000, 0.3], [$this->cpk($pneu)['rodado'], $this->cpk($pneu)['cpk']]);
        $this->veiculo->update(['tipo_hr' => true]);
        $this->assertSame(['unidade', 0], [$this->cpk($pneu)['problemas'][0]['tipo'], $this->cpk($pneu)['rodado']]);
    }

    public function test_cada_total_do_painel_bate_com_a_lista_que_ele_abre(): void
    {
        PneuRegraMedida::create(['company_id' => $this->empresa->id, 'medida' => '275/80 R22.5', 'medida_chave' => RegrasPneus::chave('275/80 R22.5'), 'estoque_minimo' => 5]);
        foreach (['1E' => 1.0, '1D' => 2.0, '2EE' => 9.0] as $posicao => $sulco) {
            $p = $this->pneu("M-{$posicao}");
            $this->operacoes->montar($this->veiculo, $p->id, $posicao, now()->toDateString(), 1000, null);
            $this->operacoes->inspecionar($p, ['data' => now()->toDateString(), 'sulco_mm' => $sulco], null);
        }
        $this->pneu('E1');
        $this->pneu('E2', ['medida' => '275/80R22,5']);
        $this->pneu('R1', ['situacao' => 'recapadora']);
        $beta = $this->criarEmpresa('Empresa Beta');
        Pneu::create(['company_id' => $beta->id, 'numero_fogo' => 'BETA', 'medida' => '275/80 R22.5', 'situacao' => 'estoque']);
        app(AvaliadorPneus::class)->avaliar($this->empresa->id);
        app(AvaliadorPneus::class)->avaliar($beta->id);

        $this->comContexto($this->usuario(['list', 'view']), $this->empresa);
        $dados = $this->props('admin.frota.pneus.painel');
        $this->assertSame(['estoque' => 2, 'montado' => 3, 'recapadora' => 1], collect($dados['estados'])->sortKeys()->all());
        foreach ($dados['estados'] as $situacao => $total) {
            $this->assertSame($total, $this->props('admin.frota.pneus.index', ['situacao' => $situacao])['pneus']['total']);
        }
        $vistos = 0;
        foreach ($dados['alertas'] as $linha) {
            foreach (['critico', 'atencao', 'informativo'] as $s) {
                $this->assertSame($linha[$s], $this->props('admin.frota.pneus.alertas.index', ['tipo' => $linha['tipo'], 'severidade' => $s])['alertas']['total'], "{$linha['tipo']} {$s}");
                $vistos += $linha[$s];
            }
        }
        $this->assertSame(3, $vistos); // dois de sulco e o estoque mínimo
        $this->assertSame([['id' => $this->veiculo->id, 'prefixo' => $this->veiculo->prefixo, 'critico' => 1, 'atencao' => 1]], $dados['veiculos']);
        $doVeiculo = $this->props('admin.frota.pneus.alertas.index', ['veiculo' => $this->veiculo->id, 'severidade' => 'critico']);
        $this->assertSame([1, $this->veiculo->prefixo], [$doVeiculo['alertas']['total'], $doVeiculo['veiculo']]);

        // Grafias diferentes da mesma medida contam juntas, no saldo e na lista.
        $this->assertSame([['medida', 2, 5]], array_map(fn ($e) => ['medida', $e['saldo'], $e['minimo']], $dados['estoque']));
        $this->assertSame(2, $this->props('admin.frota.pneus.index', ['situacao' => 'estoque', 'medida' => '275/80 R22.5'])['pneus']['total']);
        $this->assertSame([1, 1], [$dados['sem_medicao']['total'], count($dados['posicoes_vazias']['veiculos'])]);
        $this->assertNotContains('1E', $dados['posicoes_vazias']['veiculos'][0]['posicoes']);
    }

    public function test_painel_exige_permissao(): void
    {
        $this->comContexto($this->criarUsuario($this->empresa), $this->empresa)->get(route('admin.frota.pneus.painel'))->assertForbidden();
    }

    public function test_numero_de_consultas_nao_cresce_com_os_pneus(): void
    {
        $usuario = $this->usuario(['list', 'view']);
        $modulo = \App\Models\Module::firstOrCreate(['slug' => 'frota.veiculos'], ['name' => 'Veículos', 'route_name' => 'admin.frota.veiculos.index', 'is_active' => true]);
        $usuario->modulePermissions()->create(['company_id' => $this->empresa->id, 'module_id' => $modulo->id, 'can_list' => true, 'can_view' => true]);
        $this->comContexto($usuario, $this->empresa);
        $this->medir(20000);
        $montar = function (array $posicoes) {
            foreach ($posicoes as $p) {
                $pneu = $this->pneu("P-{$p}");
                $this->operacoes->montar($this->veiculo, $pneu->id, $p, '2026-01-01', 1000, null);
                $this->operacoes->inspecionar($pneu, ['data' => '2026-01-02', 'sulco_mm' => 9], null);
            }
        };
        $rotas = [
            'lista' => route('admin.frota.pneus.index'), 'painel' => route('admin.frota.pneus.painel'),
            'alertas' => route('admin.frota.pneus.alertas.index'), 'veiculo' => route('admin.frota.veiculos.pneus.list', $this->veiculo),
        ];
        $contar = function () use ($rotas) {
            return array_map(function ($url) {
                $this->get($url)->assertOk(); // aquece o que é guardado por requisição anterior
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->get($url)->assertOk();
                DB::disableQueryLog();

                return count(DB::getQueryLog());
            }, $rotas);
        };

        $montar(['1E']);
        $poucos = $contar();
        $montar(['1D', '2EE', '2EI', '2DI', '2DE']);
        for ($i = 0; $i < 14; $i++) {
            $this->eventos("L{$i}", [['montagem', 1000, 'km'], ['desmontagem', 2000, 'km']]);
        }
        $this->assertSame($poucos, $contar());
    }

    private function props(string $rota, array $parametros = []): array
    {
        $dados = [];
        $this->get(route($rota, $parametros))->assertOk()->assertInertia(function (AssertableInertia $p) use (&$dados) {
            $dados = $p->toArray()['props'];
        });

        return $dados;
    }

    private function usuario(array $habilidades, ?Company $empresa = null): User
    {
        $usuario = $this->criarUsuario($empresa ??= $this->empresa);
        $modulo = \App\Models\Module::firstOrCreate(['slug' => 'frota.pneus'], ['name' => 'Pneus', 'route_name' => 'admin.frota.pneus.index', 'is_active' => true]);
        \App\Models\ModulePermission::withoutGlobalScopes()->create(['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id]
            + collect(['list', 'view', 'create', 'edit', 'delete'])->mapWithKeys(fn ($h) => ["can_$h" => in_array($h, $habilidades, true)])->all());

        return $usuario;
    }

    private function pneu(string $numero, array $extra = []): Pneu
    {
        return Pneu::create($extra + ['company_id' => $this->empresa->id, 'numero_fogo' => $numero, 'medida' => '275/80 R22.5', 'dot' => '0126', 'situacao' => 'estoque', 'vida_atual' => 0]);
    }

    /** Histórico importado, sem passar pelas validações das operações. */
    private function eventos(string $numero, array $eventos, array $extra = []): Pneu
    {
        $pneu = $this->pneu($numero, $extra);
        foreach ($eventos as $i => [$tipo, $medicao, $unidade]) {
            PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $pneu->id, 'tipo' => $tipo, 'medicao' => $medicao, 'medicao_tipo' => $unidade,
                'veiculo_id' => $tipo === 'recapagem' ? null : $this->veiculo->id, 'data' => now()->subDays(30 - $i)->toDateString()]);
        }

        return $pneu;
    }

    private function medir(int $km): void
    {
        $this->veiculo->quilometragens()->create(['company_id' => $this->empresa->id, 'quilometragem_atual' => $km, 'quilometragem_nova' => $km, 'data_quilometragem' => now()]);
    }

    private function cpk(Pneu $pneu): array
    {
        return app(CalculadorCpkPneu::class)->calcular($pneu->fresh());
    }
}
