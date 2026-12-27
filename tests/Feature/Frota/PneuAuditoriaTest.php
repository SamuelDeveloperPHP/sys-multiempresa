<?php

namespace Tests\Feature\Frota;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\PneuOperacao;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\User;
use App\Services\Frota\CalculadorCpkPneu;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/** Registro de quem alterou, reenvio sem duplicar e diagnóstico dos dados. */
class PneuAuditoriaTest extends AdminFrotaTestCase
{
    private Company $empresa;
    private Veiculo $veiculo;
    private PneuOperationService $operacoes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = $this->criarEmpresa('Empresa Alfa');
        CompanyContext::set($this->empresa);
        $this->veiculo = $this->criarVeiculo($this->empresa, ['config_pneus' => 'passeio_4x2', 'tipo_km' => true, 'tipo_hr' => false]);
        $this->operacoes = app(PneuOperationService::class);
    }

    public function test_registro_conta_a_vida_do_pneu_do_cadastro_ao_sucateamento(): void
    {
        $usuario = $this->entrar(['list', 'view', 'create', 'edit', 'delete']);
        $this->post(route('admin.frota.pneus.store'), ['numero_fogo' => 'A1', 'medida' => '225/75 R16', 'valor_compra' => 900])->assertSessionHas('success');
        $pneu = Pneu::sole();
        $v = ['data' => '2026-12-01'];
        $this->put(route('admin.frota.pneus.update', $pneu), ['numero_fogo' => 'A1', 'medida' => '225/75 R16', 'valor_compra' => 950, 'versao' => $pneu->fresh()->updated_at->toJSON()])->assertSessionHas('success');
        $this->post(route('admin.frota.veiculos.pneus.montar', $this->veiculo), $v + ['pneu_id' => $pneu->id, 'posicao' => '1E', 'medicao' => 100])->assertSessionHas('success');
        $this->post(route('admin.frota.veiculos.pneus.rodiziar', $this->veiculo), $v + ['pneu_id' => $pneu->id, 'nova_posicao' => '1D', 'medicao' => 200])->assertSessionHas('success');
        $this->post(route('admin.frota.pneus.inspecionar', $pneu), $v + ['sulco_mm' => 8])->assertSessionHas('success');
        $this->post(route('admin.frota.veiculos.pneus.desmontar', $this->veiculo), $v + ['pneu_id' => $pneu->id, 'medicao' => 300, 'destino' => 'recapadora', 'observacao' => 'Banda gasta'])->assertSessionHas('success');
        $this->post(route('admin.frota.pneus.recapar', $pneu), $v + ['valor' => 400])->assertSessionHas('success');
        $evento = $pneu->movimentacoes()->where('tipo', 'desmontagem')->sole();
        $this->patch(route('admin.frota.pneus.medicao', [$pneu, $evento]), ['medicao' => 350, 'medicao_tipo' => 'km', 'motivo' => 'Leitura errada'])->assertSessionHas('success');
        $this->post(route('admin.frota.pneus.sucatear', $pneu), $v + ['observacao' => 'Carcaça trincada'])->assertSessionHas('success');

        $tela = $this->props('admin.frota.pneus.registro.index', ['pneu' => 'A1'])['operacoes']['data'];
        $this->assertSame(['Sucateamento', 'Correção de medição', 'Recapagem', 'Desmontagem', 'Inspeção', 'Rodízio', 'Montagem', 'Edição', 'Cadastro'], array_column($tela, 'acao'));
        $this->assertSame([[$usuario->name, 'Painel']], array_values(array_unique(array_map(fn ($o) => [$o['quem'], $o['origem']], $tela), SORT_REGULAR)));
        $por = collect($tela)->keyBy('acao');
        $mudou = fn ($acao) => collect($por[$acao]['pneus'][0]['mudancas'])->map(fn ($m) => "{$m['campo']}: ".($m['antes'] ?? '-').' > '.($m['depois'] ?? '-'))->all();
        $this->assertSame(['Situação: Estoque > Montado', "Veículo: - > {$this->veiculo->prefixo}", 'Posição: - > 1E'], $mudou('Montagem'));
        $this->assertSame(['Posição: 1E > 1D'], $mudou('Rodízio'));
        $this->assertSame(['Situação: Montado > Recapadora', "Veículo: {$this->veiculo->prefixo} > -", 'Posição: 1D > -'], $mudou('Desmontagem'));
        $this->assertSame(['Vida: Novo > 1ª vida', 'Situação: Recapadora > Estoque'], $mudou('Recapagem'));
        $this->assertSame(['Medição: 300 km > 350 km'], $mudou('Correção de medição'));
        $this->assertSame([], $mudou('Inspeção'));
        $this->assertCount(1, $mudou('Edição'));
        $this->assertSame(['Banda gasta', 'Leitura errada', 'Carcaça trincada'], [$por['Desmontagem']['motivo'], $por['Correção de medição']['motivo'], $por['Sucateamento']['motivo']]);
        $this->assertSame($this->veiculo->prefixo, $por['Montagem']['veiculo']);
    }

    public function test_operacao_recusada_nao_deixa_registro_e_a_chave_pode_ser_usada_de_novo(): void
    {
        [$a, $b] = [$this->pneu('A1'), $this->pneu('A2')];
        $this->operacoes->montar($this->veiculo, $a->id, '1E', '2026-12-01', 100, null);
        $chave = (string) Str::uuid();
        try {
            $this->operacoes->montar($this->veiculo, $b->id, '1E', '2026-12-01', 100, null, $chave);
            $this->fail('A posição está ocupada.');
        } catch (DomainException) {
            $this->assertSame(1, PneuOperacao::count());
        }
        $this->operacoes->montar($this->veiculo, $b->id, '1D', '2026-12-01', 100, null, $chave);
        $this->assertSame([2, 'montado'], [PneuOperacao::count(), $b->fresh()->situacao]);
    }

    public function test_reenvio_devolve_o_mesmo_resultado_sem_registrar_de_novo(): void
    {
        $this->entrar(['list', 'view', 'edit']);
        $pneu = $this->pneu('A1', ['situacao' => 'recapadora']);
        $dados = ['data' => '2026-12-01', 'valor' => 400, 'chave' => (string) Str::uuid()];
        foreach ([1, 2] as $vez) {
            $this->post(route('admin.frota.pneus.recapar', $pneu), $dados)->assertSessionHas('success', 'Recapagem registrada (agora 1ª vida).');
        }
        $inspecao = ['data' => '2026-12-01', 'sulco_mm' => 9, 'chave' => (string) Str::uuid()];
        foreach ([1, 2] as $vez) {
            $this->post(route('admin.frota.pneus.inspecionar', $pneu), $inspecao)->assertSessionHas('success');
        }
        $this->assertSame([1, 1, 1], [$pneu->fresh()->vida_atual, $pneu->movimentacoes()->count(), $pneu->inspecoes()->count()]);

        // A mesma chave com outros dados não pode fingir que deu certo.
        $this->post(route('admin.frota.pneus.inspecionar', $pneu), ['sulco_mm' => 3] + $inspecao)->assertSessionHas('error');
        $this->post(route('admin.frota.pneus.inspecionar', $pneu), ['chave' => 'abc'] + $inspecao)->assertSessionHasErrors('chave');
        $this->assertSame(1, $pneu->inspecoes()->count());

        // A chave vale por empresa.
        $beta = $this->criarEmpresa('Empresa Beta');
        CompanyContext::set($beta);
        $outro = Pneu::create(['company_id' => $beta->id, 'numero_fogo' => 'B1', 'situacao' => 'estoque', 'vida_atual' => 0]);
        $this->operacoes->inspecionar($outro, ['data' => '2026-12-01', 'sulco_mm' => 9], null, $inspecao['chave']);
        $this->assertSame(1, $outro->inspecoes()->count());
    }

    public function test_edicao_nao_grava_por_cima_do_que_mudou_depois_que_a_tela_abriu(): void
    {
        $this->entrar(['list', 'view', 'edit']);
        $pneu = $this->pneu('A1', ['situacao' => 'recapadora']);
        $versao = $pneu->fresh()->updated_at->toJSON();
        $this->travel(5)->seconds();
        $this->operacoes->recapar($pneu, ['data' => '2026-12-01'], null);
        $dados = ['numero_fogo' => 'A1', 'vida_atual' => 0, 'marca' => 'Nova'];
        $this->put(route('admin.frota.pneus.update', $pneu), $dados + ['versao' => $versao])->assertSessionHas('error');
        $this->assertSame([1, null], [$pneu->fresh()->vida_atual, $pneu->fresh()->marca]);
        $this->put(route('admin.frota.pneus.update', $pneu), ['vida_atual' => 1] + $dados + ['versao' => $pneu->fresh()->updated_at->toJSON()])->assertSessionHas('success');
        $this->assertSame('Nova', $pneu->fresh()->marca);
    }

    public function test_pneu_removido_com_a_tela_aberta_da_mensagem_e_nao_pagina_de_erro(): void
    {
        $this->entrar(['list', 'view', 'edit', 'delete']);
        [$a, $b] = [$this->pneu('A1'), $this->pneu('A2')];
        $this->operacoes->montar($this->veiculo, $a->id, '1E', '2026-12-01', 100, null);
        $this->delete(route('admin.frota.pneus.destroy', $b))->assertSessionHas('success');
        $v = ['pneu_id' => $b->id, 'data' => '2026-12-02', 'medicao' => 200];
        $this->post(route('admin.frota.veiculos.pneus.montar', $this->veiculo), $v + ['posicao' => '1D'])->assertSessionHas('error', 'Este pneu não está mais no cadastro. Atualize a tela.');
        $this->post(route('admin.frota.veiculos.pneus.trocar', $this->veiculo), $v + ['posicao' => '1E', 'destino' => 'estoque'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('montado', $a->fresh()->situacao);
    }

    public function test_veiculo_com_pneu_montado_nao_pode_ser_removido_nem_perder_a_posicao(): void
    {
        $this->entrar(['list', 'view', 'edit', 'delete']);
        $pneu = $this->pneu('A1');
        $this->operacoes->montar($this->veiculo, $pneu->id, '1E', '2026-12-01', 100, null);
        $this->delete(route('admin.frota.veiculos.destroy', $this->veiculo))->assertSessionHas('error', 'Este veículo tem 1 pneu montado. Desmonte antes de remover o veículo.');
        $this->put(route('admin.frota.veiculos.pneus.config', $this->veiculo), ['config_pneus' => null])->assertSessionHas('error');
        $this->assertSame(['passeio_4x2', false], [$this->veiculo->fresh()->config_pneus, $this->veiculo->fresh()->trashed()]);
        $this->put(route('admin.frota.veiculos.pneus.config', $this->veiculo), ['config_pneus' => 'caminhao_toco'])->assertSessionHas('success');

        $this->operacoes->desmontar($this->veiculo->fresh(), $pneu->id, '2026-12-02', 200, 'estoque', null, null);
        $this->delete(route('admin.frota.veiculos.destroy', $this->veiculo))->assertSessionHas('success');
        $this->assertTrue($this->veiculo->fresh()->trashed());
    }

    public function test_diagnostico_acha_e_corrige_cada_caso_uma_unica_vez(): void
    {
        $this->veiculo->quilometragens()->create(['company_id' => $this->empresa->id, 'quilometragem_atual' => 5000, 'quilometragem_nova' => 5000, 'data_quilometragem' => now()]);
        $outro = $this->criarVeiculo($this->empresa, ['config_pneus' => 'passeio_4x2', 'tipo_km' => true, 'tipo_hr' => false]);
        $outro->quilometragens()->create(['company_id' => $this->empresa->id, 'quilometragem_atual' => 7000, 'quilometragem_nova' => 7000, 'data_quilometragem' => now()]);
        $montar = function (string $n, Veiculo $v, string $pos) {
            $p = $this->pneu($n);
            $this->operacoes->montar($v, $p->id, $pos, '2026-12-01', 1000, null);

            return $p;
        };
        $refazer = $montar('REFAZER', $this->veiculo, '1E');
        DB::table('pneu_montagens_ativas')->where('pneu_id', $refazer->id)->delete();
        $solto = $this->pneu('SOLTO', ['situacao' => 'montado']);
        $marcar = $montar('MARCAR', $this->veiculo, '1D');
        DB::table('pneus')->where('id', $marcar->id)->update(['situacao' => 'estoque']);
        $liberar = $montar('LIBERAR', $this->veiculo, '2E');
        PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $liberar->id, 'tipo' => 'desmontagem', 'veiculo_id' => $this->veiculo->id, 'medicao' => 1500, 'medicao_tipo' => 'km', 'data' => '2026-12-02']);
        DB::table('pneus')->where('id', $liberar->id)->update(['situacao' => 'estoque']);
        $preso = $montar('PRESO', $outro, '1E');
        DB::table('veiculos')->where('id', $outro->id)->update(['deleted_at' => now()]);
        $restaurar = $montar('RESTAURAR', $this->veiculo, '2D');
        DB::table('pneus')->where('id', $restaurar->id)->update(['deleted_at' => now()]);
        $vida = $this->pneu('VIDA', ['situacao' => 'recapadora']);
        $this->operacoes->recapar($vida, ['data' => '2026-12-01'], null);
        DB::table('pneus')->where('id', $vida->id)->update(['vida_atual' => 0]);
        $this->pneu('SUCATA', ['situacao' => 'sucata']);
        $this->pneu('N 7');
        $this->pneu('N7');
        $beta = $this->criarEmpresa('Empresa Beta');
        Pneu::create(['company_id' => $beta->id, 'numero_fogo' => 'BETA', 'situacao' => 'montado', 'vida_atual' => 0]);

        $diagnostico = app(DiagnosticoPneus::class);
        $achados = fn () => $diagnostico->listar($this->empresa->id)->map(fn ($a) => "{$a['tipo']}:{$a['numero_fogo']}")->all();
        $manuais = ['sucata_sem_data:SUCATA', 'numero_parecido:N 7'];
        $this->assertSame(['montado_sem_posicao:REFAZER', 'montado_sem_posicao:SOLTO', 'posicao_sem_montado:LIBERAR', 'posicao_sem_montado:MARCAR',
            'veiculo_removido:PRESO', 'pneu_removido:RESTAURAR', 'vida_menor:VIDA', 'historico_incompleto:MARCAR', ...$manuais], $achados());

        // O relatório não altera nada; aplicar exige a empresa e a confirmação.
        $antes = PneuOperacao::count();
        $this->artisan('frota:reconciliar-pneus')->expectsOutputToContain('Nada foi alterado.')->assertSuccessful();
        $this->artisan('frota:reconciliar-pneus --aplicar')->assertExitCode(2);
        $this->artisan("frota:reconciliar-pneus --empresa={$this->empresa->id} --aplicar")->expectsConfirmation('Aplicar 7 correções nesta empresa?', 'no')->assertSuccessful();
        $this->assertSame([$antes, 10], [PneuOperacao::count(), count($achados())]);

        // Pela tela, com permissão, motivo e registro.
        $dados = ['tipo' => 'montado_sem_posicao', 'motivo' => 'Conferido no pátio'];
        $this->entrar(['list']);
        $this->post(route('admin.frota.pneus.diagnostico.corrigir', $refazer->id), $dados)->assertForbidden();
        $editor = $this->entrar(['list', 'view', 'edit']);
        $this->post(route('admin.frota.pneus.diagnostico.corrigir', $refazer->id), ['motivo' => ''] + $dados)->assertSessionHasErrors('motivo');
        $this->post(route('admin.frota.pneus.diagnostico.corrigir', $refazer->id), $dados)->assertSessionHas('success', "Correção feita: Montar de novo em {$this->veiculo->prefixo}, posição 1E.");
        $this->post(route('admin.frota.pneus.diagnostico.corrigir', $refazer->id), $dados)->assertSessionHas('error', 'Este problema não existe mais. Atualize a tela.');
        $op = PneuOperacao::latest('id')->first();
        // O MySQL guarda as chaves do JSON em outra ordem.
        $this->assertEquals(['reconciliacao', $editor->id, 'Conferido no pátio', ['veiculo_id' => $this->veiculo->id, 'posicao' => '1E']], [$op->tipo, $op->user_id, $op->motivo, $op->itens->sole()->depois]);

        $this->artisan("frota:reconciliar-pneus --empresa={$this->empresa->id} --aplicar --force")->assertSuccessful();
        // Depois da correção, a montagem sem saída do SOLTO não existe e só sobram os casos de conferência.
        $this->assertSame($manuais, $achados());
        $this->assertSame(['estoque', 'montado', 'estoque', 'estoque', 1], [$solto->fresh()->situacao, $marcar->fresh()->situacao, $liberar->fresh()->situacao, $preso->fresh()->situacao, $vida->fresh()->vida_atual]);
        $this->assertNotNull($restaurar->fresh());
        $saida = $preso->movimentacoes()->where('tipo', 'desmontagem')->sole();
        $this->assertSame([7000, 6000], [$saida->medicao, app(CalculadorCpkPneu::class)->calcular($preso->fresh())['rodado']]);
        $total = PneuOperacao::count();
        $this->artisan("frota:reconciliar-pneus --empresa={$this->empresa->id} --aplicar --force")->expectsOutputToContain('Não há correção para aplicar.')->assertSuccessful();
        $this->assertSame($total, PneuOperacao::count());
        $this->assertSame('montado', Pneu::withoutGlobalScopes()->where('numero_fogo', 'BETA')->sole()->situacao);
    }

    /** O diagnóstico separa os suspeitos com uma leitura própria; ela não pode divergir do cálculo do CPK. */
    public function test_historico_incompleto_e_o_mesmo_que_o_calculo_do_cpk_aponta(): void
    {
        $outro = $this->criarVeiculo($this->empresa);
        mt_srand(7);
        foreach (range(1, 120) as $i) {
            $pneu = $this->pneu("S{$i}", ['situacao' => ['estoque', 'montado', 'sucata', 'recapadora'][mt_rand(0, 3)]]);
            foreach (range(1, mt_rand(1, 6)) as $dia) {
                $tipo = ['montagem', 'desmontagem', 'montagem', 'desmontagem', 'rodizio', 'recapagem', 'conserto', 'sucateamento'][mt_rand(0, 7)];
                PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $pneu->id, 'tipo' => $tipo, 'data' => sprintf('2026-11-%02d', mt_rand(1, 9)),
                    'veiculo_id' => mt_rand(0, 4) ? $this->veiculo->id : $outro->id, 'medicao' => 1000 * $dia, 'medicao_tipo' => 'km']);
            }
        }
        $esperado = collect(app(CalculadorCpkPneu::class)->emLote(Pneu::all()))
            ->map(fn ($c) => collect($c['problemas'])->where('tipo', 'evento')->pluck('mensagem')->sort()->values()->all())->filter()->sortKeys()->all();
        $achado = app(DiagnosticoPneus::class)->listar($this->empresa->id)->where('tipo', 'historico_incompleto')
            ->groupBy('pneu_id')->map(fn ($g) => $g->pluck('detalhe')->sort()->values()->all())->sortKeys()->all();
        $this->assertSame($esperado, $achado);
        $this->assertGreaterThan(50, count($achado));
        $this->assertLessThan(120, count($achado));
    }

    public function test_telas_respeitam_permissao_e_empresa(): void
    {
        $this->operacoes->inspecionar($this->pneu('A1'), ['data' => '2026-12-01', 'sulco_mm' => 9], null);
        $beta = $this->criarEmpresa('Empresa Beta');
        $alheio = Pneu::create(['company_id' => $beta->id, 'numero_fogo' => 'BETA', 'situacao' => 'montado', 'vida_atual' => 0]);
        $this->entrar([]);
        foreach (['registro', 'diagnostico'] as $tela) {
            $this->get(route("admin.frota.pneus.{$tela}.index"))->assertForbidden();
        }
        $this->entrar(['list', 'edit']);
        $this->assertSame([], $this->props('admin.frota.pneus.diagnostico.index')['problemas']);
        $this->post(route('admin.frota.pneus.diagnostico.corrigir', $alheio->id), ['tipo' => 'montado_sem_posicao', 'motivo' => 'Tentativa'])->assertSessionHas('error');
        $this->comContexto($this->usuario(['list'], $beta), $beta);
        $this->assertSame(0, $this->props('admin.frota.pneus.registro.index')['operacoes']['total']);
        $this->assertSame(1, $this->props('admin.frota.pneus.diagnostico.index')['problemas'][0]['total']);
    }

    public function test_filtro_de_data_usa_o_dia_de_sao_paulo(): void
    {
        $this->entrar(['list']);
        $this->travelTo('2026-12-02 01:30:00'); // 22h30 do dia 1º em São Paulo
        $this->operacoes->inspecionar($this->pneu('A1'), ['data' => '2026-12-01', 'sulco_mm' => 9], null);
        $total = fn ($de, $ate) => $this->props('admin.frota.pneus.registro.index', ['de' => $de, 'ate' => $ate])['operacoes']['total'];
        $this->assertSame([1, 0], [$total('2026-12-01', '2026-12-01'), $total('2026-12-02', '2026-12-02')]);
        $this->assertSame('01/12/2026 22:30', $this->props('admin.frota.pneus.registro.index')['operacoes']['data'][0]['quando']);
    }

    private function entrar(array $habilidades): User
    {
        $this->comContexto($usuario = $this->usuario($habilidades), $this->empresa);

        return $usuario;
    }

    private function usuario(array $habilidades, ?Company $empresa = null): User
    {
        $usuario = $this->criarUsuario($empresa ??= $this->empresa);
        foreach ($habilidades ? ['pneus', 'veiculos'] : [] as $m) {
            $modulo = Module::firstOrCreate(['slug' => "frota.{$m}"], ['name' => $m, 'route_name' => "admin.frota.{$m}.index", 'is_active' => true]);
            $usuario->modulePermissions()->create(['company_id' => $empresa->id, 'module_id' => $modulo->id] + collect($habilidades)->mapWithKeys(fn ($h) => ["can_$h" => true])->all());
        }

        return $usuario;
    }

    private function props(string $rota, array $parametros = []): array
    {
        $dados = [];
        $this->get(route($rota, $parametros))->assertOk()->assertInertia(function (AssertableInertia $p) use (&$dados) {
            $dados = $p->toArray()['props'];
        });

        return $dados;
    }

    private function pneu(string $numero, array $extra = []): Pneu
    {
        return Pneu::create($extra + ['company_id' => $this->empresa->id, 'numero_fogo' => $numero, 'medida' => '225/75 R16', 'situacao' => 'estoque', 'vida_atual' => 0]);
    }
}
