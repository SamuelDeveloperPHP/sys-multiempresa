<?php

namespace Tests\Feature\Frota;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuAlertaEnvio;
use App\Models\Frota\PneuInspecao;
use App\Models\Frota\PneuPolitica;
use App\Models\Frota\PneuRegraMedida;
use App\Models\Frota\Veiculo;
use App\Models\User;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\RegrasPneus;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

class PneuAlertasTest extends AdminFrotaTestCase
{
    private Company $empresa;
    private Veiculo $caminhao;
    private PneuOperationService $operacoes;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
        Carbon::setTestNow('2026-12-29 15:00:00'); // terça-feira
        $this->empresa = $this->criarEmpresa('Empresa Alfa');
        $this->empresa->update(['email' => 'frota@alfa.test']);
        CompanyContext::set($this->empresa);
        $this->caminhao = $this->criarVeiculo($this->empresa, ['config_pneus' => 'caminhao_toco']);
        $this->operacoes = app(PneuOperationService::class);
    }

    public function test_sulco_abre_uma_vez_piora_e_se_resolve(): void
    {
        $pneu = $this->montado('A1', '1E');
        $this->inspecionar($pneu, 2.5);
        $alerta = $this->aberto('sulco', $pneu);
        $this->assertSame('atencao', $alerta->severidade);
        $this->assertSame([$this->caminhao->id, '1E'], [$alerta->veiculo_id, $alerta->posicao]);

        app(AvaliadorPneus::class)->avaliar($this->empresa->id);
        $this->assertSame(1, PneuAlerta::where('tipo', 'sulco')->count(), 'avaliar de novo não repete o alerta');

        // Reconhecido e já avisado: ao piorar, volta a pedir atenção.
        $alerta->update(['reconhecido_em' => now(), 'avisado_em' => now()]);
        $this->inspecionar($pneu, 1.2);
        $alerta->refresh();
        $this->assertSame('critico', $alerta->severidade);
        $this->assertNull($alerta->reconhecido_em);
        $this->assertNull($alerta->avisado_em);
        $this->assertNotNull($alerta->agravado_em);

        $this->operacoes->desmontar($this->caminhao, $pneu->id, '2026-12-29', 1100, 'estoque', null, null);
        $this->assertNotNull($alerta->refresh()->resolvido_em);
        $this->assertNull($alerta->chave_aberta);

        $this->operacoes->montar($this->caminhao, $pneu->id, '1D', '2026-12-29', 1100, null);
        $this->assertNotSame($alerta->id, $this->aberto('sulco', $pneu)->id, 'um problema novo abre outro alerta e preserva o histórico');
    }

    public function test_inspecao_sem_sulco_nao_esconde_o_sulco_baixo(): void
    {
        $pneu = $this->montado('A1', '1E');
        $this->inspecionar($pneu, 1.0);
        $this->inspecionar($pneu, null, 100);

        $this->assertSame('critico', $this->aberto('sulco', $pneu)->severidade);
    }

    public function test_sulco_da_vida_anterior_nao_vale_depois_da_recapagem(): void
    {
        $pneu = $this->montado('A1', '1E');
        $this->inspecionar($pneu, 1.0);
        $this->operacoes->desmontar($this->caminhao, $pneu->id, '2026-12-29', 1100, 'recapadora', null, null);
        Carbon::setTestNow(now()->addMinute());
        $this->operacoes->recapar($pneu, ['data' => '2026-12-29', 'valor' => 500], null);
        $this->operacoes->montar($this->caminhao, $pneu->id, '1E', '2026-12-29', 1100, null);

        $this->assertNull($this->aberto('sulco', $pneu));
        $this->inspecionar($pneu, 2.0);
        $this->assertNotNull($this->aberto('sulco', $pneu));
    }

    public function test_pressao_usa_a_faixa_da_medida_e_do_eixo(): void
    {
        $this->regra(['pressao_min' => 90, 'pressao_max' => 110, 'pressao_dianteiro_min' => 105, 'pressao_dianteiro_max' => 120]);
        $dianteiro = $this->montado('D', '1E');
        $traseiro = $this->montado('T', '2EE');
        $semRegra = $this->montado('S', '2EI', ['medida' => '225/75 R16']);
        foreach ([$dianteiro, $traseiro, $semRegra] as $pneu) {
            $this->inspecionar($pneu, 10, 100);
        }

        $this->assertSame('Pressão de 100,0 psi, abaixo do mínimo de 105 psi', $this->aberto('pressao', $dianteiro)->mensagem);
        $this->assertNull($this->aberto('pressao', $traseiro));
        $this->assertNull($this->aberto('pressao', $semRegra));

        $this->inspecionar($traseiro, 10, 71);
        $this->assertSame('critico', $this->aberto('pressao', $traseiro)->severidade);
        $this->inspecionar($traseiro, 10, 115);
        $this->assertStringContainsString('acima do máximo de 110', $this->aberto('pressao', $traseiro)->mensagem);
        $this->inspecionar($traseiro, 10, 100);
        $this->assertNull($this->aberto('pressao', $traseiro));
    }

    public function test_diferencia_pneu_sem_inspecao_de_inspecao_vencida(): void
    {
        $nunca = $this->montado('N', '1E', [], '2026-11-01');
        $recente = $this->montado('R', '1D', [], '2026-12-20');
        $vencida = $this->montado('V', '2EE', [], '2026-11-01');
        $noPrazo = $this->montado('P', '2EI', [], '2026-11-01');
        $this->inspecionar($vencida, 10, null, '2026-11-28');
        $this->inspecionar($noPrazo, 10, null, '2026-11-29'); // completa 30 dias hoje

        $this->assertSame('atencao', $this->aberto('sem_inspecao', $nunca)->severidade);
        $this->assertSame('informativo', $this->aberto('sem_inspecao', $recente)->severidade);
        $this->assertNotNull($this->aberto('inspecao_vencida', $vencida));
        $this->assertNull($this->aberto('sem_inspecao', $vencida));
        $this->assertNull($this->aberto('inspecao_vencida', $noPrazo));
    }

    public function test_idade_pelo_dot(): void
    {
        $vencido = $this->montado('V', '1E', ['dot' => '2016']);
        $estoque = $this->pneu('E', ['dot' => '2016']);
        $proximo = $this->pneu('P', ['dot' => '2017']);
        $novo = $this->pneu('N', ['dot' => '2024']);
        $invalido = $this->pneu('I', ['dot' => '9925']);
        $ausente = $this->pneu('A');
        $sucata = $this->pneu('S', ['dot' => '2010', 'situacao' => 'sucata']);
        app(AvaliadorPneus::class)->avaliar($this->empresa->id);

        $this->assertSame('critico', $this->aberto('dot_vencido', $vencido)->severidade);
        $this->assertSame('atencao', $this->aberto('dot_vencido', $estoque)->severidade);
        $this->assertStringContainsString('limite de 10 anos em 05/2027', $this->aberto('dot_proximo', $proximo)->mensagem);
        $this->assertStringContainsString('semana 99', $this->aberto('dot_invalido', $invalido)->mensagem);
        $this->assertSame('informativo', $this->aberto('dot_ausente', $ausente)->severidade);
        foreach ([$novo, $sucata] as $pneu) {
            $this->assertSame(0, PneuAlerta::where('pneu_id', $pneu->id)->count());
        }
    }

    public function test_estoque_minimo_conta_so_o_que_esta_pronto_para_montar(): void
    {
        $this->regra(['estoque_minimo' => 2]);
        $this->pneu('E1', ['medida' => '275/80R22,5']); // a mesma medida, escrita de outro jeito
        $sai = $this->pneu('E2');
        $this->pneu('C', ['situacao' => 'conserto']);
        app(AvaliadorPneus::class)->avaliar($this->empresa->id);
        $this->assertSame(0, PneuAlerta::where('tipo', 'estoque_minimo')->count());

        $this->operacoes->montar($this->caminhao, $sai->id, '1E', '2026-12-29', 1000, null);
        $alerta = PneuAlerta::where('tipo', 'estoque_minimo')->sole();
        $this->assertSame(['atencao', 'Saldo de 1 em 275/80 R22.5; o mínimo é 2'], [$alerta->severidade, $alerta->mensagem]);

        $this->operacoes->desmontar($this->caminhao, $sai->id, '2026-12-29', 1000, 'estoque', null, null);
        $this->assertNotNull($alerta->refresh()->resolvido_em);
    }

    public function test_limite_de_recapagens_bloqueia_no_servidor(): void
    {
        $this->politica(['vidas_max' => 1]);
        $this->regra(['vidas_max' => 2], '225/75 R16');
        $this->assertSame([1, 2], [RegrasPneus::daEmpresa($this->empresa->id)->limiteVidas('275/80 R22.5'), RegrasPneus::daEmpresa($this->empresa->id)->limiteVidas('225/75R16')]);

        $noLimite = $this->pneu('L', ['vida_atual' => 1, 'situacao' => 'recapadora']);
        $this->assertDomainException(fn () => $this->operacoes->recapar($noLimite, ['data' => '2026-12-29'], null), 'limite de recapagens (1)');
        $this->assertSame([1, 'recapadora'], [$noLimite->fresh()->vida_atual, $noLimite->fresh()->situacao]);
        $this->assertSame(0, $noLimite->movimentacoes()->count());

        $montado = $this->montado('M', '1E', ['vida_atual' => 1]);
        $this->assertSame('informativo', $this->aberto('limite_vidas', $montado)->severidade);
        $this->assertDomainException(fn () => $this->operacoes->desmontar($this->caminhao, $montado->id, '2026-12-29', 1, 'recapadora', null, null), 'Escolha outro destino');
        $novo = $this->pneu('NOVO');
        $this->assertDomainException(fn () => $this->operacoes->trocar($this->caminhao, $novo->id, '1E', '2026-12-29', 1, 'recapadora', null, null), 'Escolha outro destino');
        $this->assertSame('montado', $montado->fresh()->situacao);

        $outraMedida = $this->pneu('O', ['medida' => '225/75R16', 'vida_atual' => 1, 'situacao' => 'recapadora']);
        $this->assertSame(2, $this->operacoes->recapar($outraMedida, ['data' => '2026-12-29'], null));
    }

    public function test_falha_da_avaliacao_nao_desfaz_a_operacao(): void
    {
        $this->mock(AvaliadorPneus::class, function ($m) {
            $m->makePartial()->shouldReceive('avaliar')->andThrow(new \RuntimeException('banco ocupado'));
        });
        $pneu = $this->pneu('A1');
        app(PneuOperationService::class)->montar($this->caminhao, $pneu->id, '1E', '2026-12-29', 1000, null);

        $this->assertSame('montado', $pneu->fresh()->situacao);
    }

    public function test_email_sai_uma_vez_so_e_o_informativo_fica_no_painel(): void
    {
        $this->inspecionar($this->montado('CRITICO', '1E'), 1.0);
        $this->artisan('frota:alertar-pneus')->assertSuccessful();

        $this->assertCount(1, $this->mensagens());
        $texto = $this->mensagens()[0]->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('CRÍTICO (1)', $texto);
        $this->assertStringContainsString("Pneu CRITICO, {$this->caminhao->prefixo} 1E: Sulco de 1,0 mm", $texto);
        $this->assertStringNotContainsString('DOT', $texto);
        $envio = PneuAlertaEnvio::sole();
        $this->assertSame(['enviado', 'novos', 1, ['frota@alfa.test']], [$envio->situacao, $envio->motivo, $envio->tentativas, $envio->destinatarios]);

        Carbon::setTestNow(now()->addDay());
        $this->artisan('frota:alertar-pneus')->assertSuccessful();
        $this->assertCount(1, $this->mensagens(), 'no dia seguinte, sem novidade, não repete');

        Carbon::setTestNow('2027-01-04 10:00:00'); // segunda-feira: resumo
        $this->artisan('frota:alertar-pneus')->assertSuccessful();
        $this->assertCount(2, $this->mensagens());

        PneuAlerta::where('tipo', 'sulco')->sole()->update(['reconhecido_em' => now()]);
        Carbon::setTestNow('2027-01-11 10:00:00');
        $this->artisan('frota:alertar-pneus')->assertSuccessful();
        $this->assertCount(2, $this->mensagens(), 'reconhecido não volta no resumo');
    }

    public function test_falha_de_email_fica_visivel_e_e_reprocessada_sem_duplicar(): void
    {
        $this->inspecionar($this->montado('A1', '1E'), 1.0);
        $this->quebrarEmail();
        $this->artisan('frota:alertar-pneus')->assertFailed();
        $envio = PneuAlertaEnvio::sole();
        $this->assertSame('falhou', $envio->situacao);
        $this->assertStringNotContainsString('segredo', $envio->erro);
        $this->assertNull($this->aberto('sulco')->avisado_em);

        $this->artisan('frota:alertar-pneus', ['--reprocessar' => true])->assertFailed();
        $this->assertSame(2, $envio->refresh()->tentativas);

        $this->consertarEmail();
        $this->artisan('frota:alertar-pneus', ['--reprocessar' => true])->assertSuccessful();
        $this->assertSame(['enviado', 3], [$envio->refresh()->situacao, $envio->tentativas]);
        $this->assertNotNull($this->aberto('sulco')->avisado_em);
        $this->artisan('frota:alertar-pneus', ['--reprocessar' => true])->assertSuccessful();
        $this->artisan('frota:alertar-pneus')->assertSuccessful();
        $this->assertCount(1, $this->mensagens());
    }

    public function test_reprocessamento_para_no_limite_e_descarta_o_que_ja_se_resolveu(): void
    {
        $pneu = $this->montado('A1', '1E');
        $this->inspecionar($pneu, 1.0);
        $this->quebrarEmail();
        $this->artisan('frota:alertar-pneus')->assertFailed();
        $envio = PneuAlertaEnvio::sole();
        for ($i = 0; $i < 8; $i++) {
            $this->artisan('frota:alertar-pneus', ['--reprocessar' => true]);
        }
        $this->assertSame(5, $envio->refresh()->tentativas);

        // A rotina do dia seguinte leva o pendente em um envio novo.
        Carbon::setTestNow(now()->addDay());
        $this->artisan('frota:alertar-pneus')->assertFailed();
        $this->assertSame(['substituido', 'falhou'], PneuAlertaEnvio::orderBy('id')->pluck('situacao')->all());

        $this->inspecionar($pneu, 12, null, '2026-12-30');
        $this->consertarEmail();
        $this->artisan('frota:alertar-pneus', ['--reprocessar' => true])->assertSuccessful();
        $this->assertSame('cancelado', PneuAlertaEnvio::latest('id')->first()->situacao);
        $this->assertCount(0, $this->mensagens());
    }

    public function test_cada_empresa_recebe_so_os_proprios_pneus(): void
    {
        $this->inspecionar($this->montado('ALFA-1', '1E'), 1.0);
        $beta = $this->criarEmpresa('Empresa Beta');
        CompanyContext::set($beta);
        $veiculo = $this->criarVeiculo($beta, ['config_pneus' => 'passeio_4x2']);
        PneuPolitica::create(['company_id' => $beta->id, 'emails' => ['oficina@beta.test']] + RegrasPneus::padrao());
        $pneu = Pneu::create(['company_id' => $beta->id, 'numero_fogo' => 'BETA-1', 'situacao' => 'estoque']);
        $this->operacoes->montar($veiculo, $pneu->id, '1E', '2026-12-29', 1, null);
        $this->operacoes->inspecionar($pneu, ['data' => '2026-12-29', 'sulco_mm' => 1.0], null);
        CompanyContext::set($this->empresa);

        $this->artisan('frota:alertar-pneus')->assertSuccessful();
        $porDestino = collect($this->mensagens())->mapWithKeys(fn ($m) => [$m->getEnvelope()->getRecipients()[0]->getAddress() => $m->getOriginalMessage()->getTextBody()]);
        $this->assertSame(['frota@alfa.test', 'oficina@beta.test'], $porDestino->keys()->sort()->values()->all());
        $this->assertStringNotContainsString('BETA-1', $porDestino['frota@alfa.test']);
        $this->assertStringNotContainsString('ALFA-1', $porDestino['oficina@beta.test']);
    }

    public function test_administrador_inativo_nao_recebe(): void
    {
        $this->empresa->update(['email' => null]);
        $ativo = $this->criarUsuario($this->empresa);
        $this->criarUsuario($this->empresa)->forceFill(['is_active' => false])->save();
        $this->criarUsuario($this->empresa, 'motorista');

        $this->artisan('frota:alertar-pneus', ['--teste' => true, '--empresa' => $this->empresa->id])->assertSuccessful();
        $this->assertSame([$ativo->email], PneuAlertaEnvio::sole()->destinatarios);
    }

    public function test_simulacao_nao_grava_nem_envia(): void
    {
        $this->inspecionar($this->montado('A1', '1E'), 1.0);
        PneuAlerta::query()->delete();
        $this->artisan('frota:alertar-pneus', ['--dry-run' => true])->expectsOutputToContain('[critico] Pneu A1')->assertSuccessful();

        $this->assertSame([0, 0], [PneuAlerta::count(), PneuAlertaEnvio::count()]);
        $this->assertCount(0, $this->mensagens());
    }

    public function test_central_lista_reconhece_e_respeita_permissao_e_empresa(): void
    {
        $this->inspecionar($pneu = $this->montado('A1', '1E'), 1.0);
        $alerta = $this->aberto('sulco', $pneu);
        $leitor = $this->usuario(['list', 'view']);
        $this->comContexto($leitor, $this->empresa)->get(route('admin.frota.pneus.alertas.index', ['severidade' => 'critico']))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Frota/Pneus/Alertas')->has('alertas.data', 1)
                ->where('alertas.data.0.numero_fogo', 'A1')->where('totais.severidade.critico', 1)->where('pode_editar', false));
        $this->post(route('admin.frota.pneus.alertas.reconhecer'), ['ids' => [$alerta->id]])->assertForbidden();
        $this->post(route('admin.frota.pneus.alertas.testar'))->assertForbidden();

        $gestor = $this->usuario(['list', 'view', 'edit']);
        $this->comContexto($gestor, $this->empresa)->post(route('admin.frota.pneus.alertas.reconhecer'), ['ids' => [$alerta->id], 'observacao' => 'Troca na sexta'])
            ->assertSessionHas('success', '1 alerta reconhecido.');
        $this->assertSame([$gestor->id, 'Troca na sexta'], [$alerta->refresh()->reconhecido_por, $alerta->reconhecido_obs]);
        $this->assertDatabaseHas('audit_logs', ['module' => 'pneu_alertas', 'action' => 'update', 'model_id' => $alerta->id, 'user_id' => $gestor->id]);
        $this->post(route('admin.frota.pneus.alertas.reconhecer'), ['ids' => [$alerta->id]])->assertSessionHas('error');
        $this->post(route('admin.frota.pneus.alertas.reconhecer'), ['ids' => [$alerta->id], 'desfazer' => true])->assertSessionHas('success');
        $this->assertNull($alerta->refresh()->reconhecido_em);

        // Outra empresa não alcança o alerta nem o envio.
        $beta = $this->criarEmpresa('Empresa Beta');
        $deFora = $this->usuario(['list', 'view', 'edit'], $beta);
        $envio = PneuAlertaEnvio::create(['company_id' => $this->empresa->id, 'motivo' => 'novos', 'situacao' => 'falhou', 'destinatarios' => ['x@alfa.test'], 'alertas' => [$alerta->id]]);
        $this->comContexto($deFora, $beta)->post(route('admin.frota.pneus.alertas.reconhecer'), ['ids' => [$alerta->id]])->assertSessionHas('error');
        $this->post(route('admin.frota.pneus.alertas.reenviar', $envio->id))->assertNotFound();
        $this->assertNull(PneuAlerta::withoutGlobalScopes()->find($alerta->id)->reconhecido_em);
    }

    public function test_salvar_regras_valida_e_reavalia(): void
    {
        $this->inspecionar($pneu = $this->montado('A1', '1E'), 4.0);
        $this->assertNull($this->aberto('sulco', $pneu));
        $gestor = $this->usuario(['list', 'edit']);
        $dados = ['sulco_minimo' => 2, 'sulco_alerta' => 5, 'inspecao_dias' => 15, 'dot_anos' => 7, 'dot_aviso_meses' => 3, 'vidas_max' => null, 'emails' => ['a@alfa.test', 'a@alfa.test']];

        $this->comContexto($gestor, $this->empresa)->put(route('admin.frota.pneus.regras.update'), ['sulco_minimo' => 1.5, 'sulco_alerta' => 1, 'emails' => ['ruim']] + $dados)
            ->assertSessionHasErrors(['sulco_minimo', 'sulco_alerta', 'emails.0']);
        $this->put(route('admin.frota.pneus.regras.update'), $dados)->assertSessionHasNoErrors();
        $this->assertSame(['a@alfa.test'], PneuPolitica::sole()->emails);
        $this->assertSame('atencao', $this->aberto('sulco', $pneu)->severidade);

        $this->post(route('admin.frota.pneus.regras.medida'), ['medida' => '275/80 R22.5', 'pressao_min' => 110, 'pressao_max' => 90])->assertSessionHasErrors('pressao_max');
        $this->post(route('admin.frota.pneus.regras.medida'), ['medida' => '275/80 R22.5', 'pressao_max' => 90, 'estoque_minimo' => 1])->assertSessionHasNoErrors();
        $this->post(route('admin.frota.pneus.regras.medida'), ['medida' => '275/80r22,5', 'estoque_minimo' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, PneuRegraMedida::sole()->estoque_minimo, 'a mesma medida não vira duas regras');
        $this->get(route('admin.frota.pneus.regras.index'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('politica.inspecao_dias', 15)->has('medidas', 1)->where('medidas.0.em_uso.total', 1)->has('medidas_sem_regra', 0));

        $this->delete(route('admin.frota.pneus.regras.medida.excluir', PneuRegraMedida::sole()->id))->assertSessionHasNoErrors();
        $this->assertNotNull(PneuAlerta::where('tipo', 'estoque_minimo')->sole()->resolvido_em);
    }

    public function test_ficha_mostra_alertas_fabricacao_e_limite(): void
    {
        $this->politica(['vidas_max' => 3]);
        $this->inspecionar($pneu = $this->montado('A1', '1E', ['dot' => '2324']), 1.0);
        $this->comContexto($this->usuario(['list', 'view']), $this->empresa)->get(route('admin.frota.pneus.show', $pneu->id))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('fabricacao', '06/2024')->where('vidas.limite', 3)->where('vidas.pode_recapar', true)
                ->has('alertas', 1)->where('alertas.0.tipo', 'sulco'));
    }

    private function usuario(array $habilidades, ?Company $empresa = null): User
    {
        $empresa ??= $this->empresa;
        $usuario = $this->criarUsuario($empresa);
        $modulo = \App\Models\Module::firstOrCreate(['slug' => 'frota.pneus'], ['name' => 'Pneus', 'route_name' => 'admin.frota.pneus.index', 'is_active' => true]);
        \App\Models\ModulePermission::withoutGlobalScopes()->create(['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id]
            + collect(['list', 'view', 'create', 'edit', 'delete'])->mapWithKeys(fn ($h) => ["can_$h" => in_array($h, $habilidades, true)])->all());

        return $usuario;
    }

    private function pneu(string $numero, array $extra = []): Pneu
    {
        return Pneu::create($extra + ['company_id' => $this->empresa->id, 'numero_fogo' => $numero, 'medida' => '275/80 R22.5', 'situacao' => 'estoque', 'vida_atual' => 0]);
    }

    private function montado(string $numero, string $posicao, array $extra = [], string $data = '2026-12-01'): Pneu
    {
        $pneu = $this->pneu($numero, $extra);
        $this->operacoes->montar($this->caminhao, $pneu->id, $posicao, $data, 1000, null);

        return $pneu;
    }

    private function inspecionar(Pneu $pneu, ?float $sulco, ?float $pressao = null, string $data = '2026-12-29'): void
    {
        $this->operacoes->inspecionar($pneu, ['data' => $data, 'sulco_mm' => $sulco, 'pressao_psi' => $pressao], null);
    }

    private function politica(array $dados): void
    {
        PneuPolitica::create($dados + ['company_id' => $this->empresa->id] + RegrasPneus::padrao());
    }

    private function regra(array $dados, string $medida = '275/80 R22.5'): void
    {
        PneuRegraMedida::create($dados + ['company_id' => $this->empresa->id, 'medida' => $medida, 'medida_chave' => RegrasPneus::chave($medida)]);
    }

    private function aberto(string $tipo, ?Pneu $pneu = null): ?PneuAlerta
    {
        return PneuAlerta::where('tipo', $tipo)->whereNull('resolvido_em')->when($pneu, fn ($q) => $q->where('pneu_id', $pneu->id))->first();
    }

    private function mensagens(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->all();
    }

    private function quebrarEmail(): void
    {
        config(['mail.default' => 'quebrado', 'mail.mailers.quebrado' => ['transport' => 'quebrado']]);
        Mail::extend('quebrado', fn () => new class extends \Symfony\Component\Mailer\Transport\AbstractTransport {
            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                throw new \Symfony\Component\Mailer\Exception\TransportException('usuario segredo recusado');
            }

            public function __toString(): string
            {
                return 'quebrado';
            }
        });
    }

    private function consertarEmail(): void
    {
        config(['mail.default' => 'array']);
    }

    private function assertDomainException(callable $acao, string $trecho): void
    {
        try {
            $acao();
        } catch (DomainException $e) {
            $this->assertStringContainsString($trecho, $e->getMessage());

            return;
        }
        $this->fail("Esperava a recusa: {$trecho}");
    }
}
