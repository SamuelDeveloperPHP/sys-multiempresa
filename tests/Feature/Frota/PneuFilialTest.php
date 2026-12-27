<?php

namespace Tests\Feature\Frota;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuMovimentacao;
use App\Models\Frota\PneuOperacao;
use App\Models\Frota\PneuRegraMedida;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\Obra;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\AvisosPneus;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/**
 * Com uma filial ativa, as telas de pneus mostram só os pneus dela. Sem filial, a empresa inteira.
 * As regras estão em docs/pneus-suporte.md, em "Filial ativa".
 */
class PneuFilialTest extends AdminFrotaTestCase
{
    private const MEDIDA = '275/80 R22.5';

    private Company $empresa;
    private Obra $a;
    private Obra $b;
    private Veiculo $veiculoA;
    private Veiculo $veiculoB;
    private PneuOperationService $operacoes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 15:00:00');
        config(['mail.default' => 'array']);
        $this->empresa = $this->criarEmpresa('Empresa Alfa');
        $this->empresa->update(['email' => 'frota@alfa.test']);
        CompanyContext::set($this->empresa);
        $this->a = Obra::create(['company_id' => $this->empresa->id, 'nome_fantasia' => 'Filial A']);
        $this->b = Obra::create(['company_id' => $this->empresa->id, 'nome_fantasia' => 'Filial B']);
        $veiculo = ['config_pneus' => 'passeio_4x2', 'tipo_km' => true, 'tipo_hr' => false];
        $this->veiculoA = $this->criarVeiculo($this->empresa, $veiculo + ['prefixo' => 'VEI-A', 'obra_id' => $this->a->id]);
        $this->veiculoB = $this->criarVeiculo($this->empresa, $veiculo + ['prefixo' => 'VEI-B', 'obra_id' => $this->b->id]);
        $this->operacoes = app(PneuOperationService::class);

        $usuario = $this->criarUsuario($this->empresa);
        $usuario->obras()->attach($this->a->id);
        foreach (['pneus', 'veiculos'] as $m) {
            $modulo = Module::firstOrCreate(['slug' => "frota.{$m}"], ['name' => $m, 'route_name' => "admin.frota.{$m}.index", 'is_active' => true]);
            $usuario->modulePermissions()->create(['company_id' => $this->empresa->id, 'module_id' => $modulo->id, 'can_list' => true, 'can_view' => true, 'can_edit' => true]);
        }
        $this->comContexto($usuario, $this->empresa);
    }

    public function test_registro_mostra_as_operacoes_dos_pneus_da_filial(): void
    {
        foreach (['A1' => $this->a, 'B1' => $this->b, 'SEM' => null] as $numero => $filial) {
            $this->operacoes->inspecionar($this->pneu($numero, $filial), ['data' => '2026-12-01', 'sulco_mm' => 9], null);
        }

        $this->naFilial($this->a);
        $this->assertSame(['A1'], $this->numerosDoRegistro());
        $this->assertSame([], $this->numerosDoRegistro(['pneu' => 'B1']));
        // Pneu sem filial só aparece na visão da empresa, como no catálogo.
        $this->naFilial(null);
        $this->assertSame(['SEM', 'B1', 'A1'], $this->numerosDoRegistro());
    }

    public function test_troca_aparece_para_a_filial_de_cada_pneu_so_com_o_pneu_dela(): void
    {
        [$sai, $entra] = [$this->pneu('SAI', $this->a), $this->pneu('ENTRA', $this->a)];
        $this->operacoes->montar($this->veiculoA, $sai->id, '1E', '2026-12-01', 100, null);
        $this->operacoes->trocar($this->veiculoA, $entra->id, '1E', '2026-12-02', 200, 'estoque', null, null);
        // O pneu que saiu foi para a outra filial: o histórico vai com ele.
        DB::table('pneus')->where('id', $sai->id)->update(['obra_id' => $this->b->id]);

        $this->naFilial($this->a);
        $this->assertSame(['ENTRA'], $this->numerosDoRegistro());

        $this->naFilial($this->b);
        $this->assertSame(['SAI', 'SAI'], $this->numerosDoRegistro());
        $tela = $this->props('admin.frota.pneus.registro.index')['operacoes']['data'];
        $this->assertSame(['Troca', 'Montagem'], array_column($tela, 'acao'));
        $this->assertSame(['Veículo fora desta filial', null], collect($tela[0]['pneus'][0]['mudancas'])->where('campo', 'Veículo')->map(fn ($m) => [$m['antes'], $m['depois']])->first());
        $this->assertStringNotContainsString('VEI-A', json_encode($tela));

        $this->naFilial(null);
        $this->assertSame(['SAI', 'ENTRA', 'SAI'], $this->numerosDoRegistro());
    }

    /** Montar o pneu em um veículo leva o pneu, e o que já foi registrado dele, para a filial do veículo. */
    public function test_pneu_montado_em_veiculo_de_outra_filial_passa_a_ser_dela(): void
    {
        $pneu = $this->pneu('MUDOU', $this->a);
        $this->operacoes->inspecionar($pneu, ['data' => '2026-12-01', 'sulco_mm' => 1], null);
        $this->operacoes->montar($this->veiculoB, $pneu->id, '1E', '2026-12-01', 100, null);
        app(AvaliadorPneus::class)->avaliar($this->empresa->id);

        $this->naFilial($this->a);
        $this->assertSame([[], 0], [$this->numerosDoRegistro(), $this->props('admin.frota.pneus.alertas.index')['alertas']['total']]);
        $this->naFilial($this->b);
        $this->assertSame(['MUDOU', 'MUDOU'], $this->numerosDoRegistro());
        $this->assertNotSame(0, $this->props('admin.frota.pneus.alertas.index')['alertas']['total']);
    }

    public function test_diagnostico_lista_so_a_filial_e_o_comando_ve_a_empresa_inteira(): void
    {
        foreach (['SOLTO-A' => $this->a, 'SOLTO-B' => $this->b, 'SOLTO-SEM' => null] as $numero => $filial) {
            $this->pneu($numero, $filial, ['situacao' => 'montado']);
        }
        $this->pneu('N 7', $this->a);
        $this->pneu('N7', $this->b);

        $this->naFilial($this->a);
        $this->assertSame(['montado_sem_posicao:SOLTO-A'], $this->problemas());
        $this->naFilial(null);
        $todos = ['montado_sem_posicao:SOLTO-A', 'montado_sem_posicao:SOLTO-B', 'montado_sem_posicao:SOLTO-SEM', 'numero_parecido:N 7'];
        $this->assertSame($todos, $this->problemas());

        Artisan::call('frota:reconciliar-pneus', ['--empresa' => $this->empresa->id, '--json' => true]);
        $this->assertSame($todos, array_map(fn ($a) => "{$a['tipo']}:{$a['numero_fogo']}", json_decode(Artisan::output(), true)[$this->empresa->id]));
        $this->artisan("frota:reconciliar-pneus --empresa={$this->empresa->id} --aplicar --force")->assertSuccessful();
        $this->assertSame(0, Pneu::where('situacao', 'montado')->count());
    }

    public function test_corrigir_pela_tela_recusa_pneu_de_outra_filial(): void
    {
        $dela = $this->pneu('SOLTO-A', $this->a, ['situacao' => 'montado']);
        $outros = [$this->pneu('SOLTO-B', $this->b, ['situacao' => 'montado']), $this->pneu('SOLTO-SEM', null, ['situacao' => 'montado'])];
        // Aqui a correção libera a posição, sem gravar nada no pneu.
        $liberar = $this->pneu('LIBERAR', $this->b);
        $this->operacoes->montar($this->veiculoB, $liberar->id, '1E', '2026-12-01', 100, null);
        PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $liberar->id, 'tipo' => 'desmontagem', 'veiculo_id' => $this->veiculoB->id, 'medicao' => 200, 'medicao_tipo' => 'km', 'data' => '2026-12-02']);
        DB::table('pneus')->where('id', $liberar->id)->update(['situacao' => 'estoque']);
        $antes = PneuOperacao::count();

        $this->naFilial($this->a);
        $recusa = 'Este pneu não é da filial selecionada. Troque para a filial dele ou para a visão geral da empresa.';
        foreach ($outros as $pneu) {
            $this->corrigir($pneu, 'montado_sem_posicao')->assertSessionHas('error', $recusa);
            $this->assertSame('montado', $pneu->fresh()->situacao);
        }
        $this->corrigir($liberar, 'posicao_sem_montado')->assertSessionHas('error', $recusa);
        $this->assertDatabaseHas('pneu_montagens_ativas', ['pneu_id' => $liberar->id]);
        $this->assertSame($antes, PneuOperacao::count());

        $this->corrigir($dela, 'montado_sem_posicao')->assertSessionHas('success', 'Correção feita: Voltar para o estoque.');
        $this->assertSame('estoque', $dela->fresh()->situacao);
        $this->naFilial(null);
        $this->corrigir($liberar, 'posicao_sem_montado')->assertSessionHas('success');
    }

    /** O veículo mudou de filial e o pneu não: a filial do pneu vê o caso, mas não altera o veículo da outra. */
    public function test_caso_que_envolve_veiculo_de_outra_filial_so_e_corrigido_na_visao_da_empresa(): void
    {
        $marcar = $this->pneu('MARCAR', $this->a);
        $this->operacoes->montar($this->veiculoA, $marcar->id, '1E', '2026-12-01', 100, null);
        DB::table('pneus')->where('id', $marcar->id)->update(['situacao' => 'estoque']);
        $refazer = $this->pneu('REFAZER', $this->a);
        $this->operacoes->montar($this->veiculoA, $refazer->id, '1D', '2026-12-01', 100, null);
        DB::table('pneu_montagens_ativas')->where('pneu_id', $refazer->id)->delete();
        DB::table('veiculos')->where('id', $this->veiculoA->id)->update(['obra_id' => $this->b->id]);

        $this->naFilial($this->a);
        $achados = collect($this->props('admin.frota.pneus.diagnostico.index')['problemas'])->keyBy('tipo')->map(fn ($p) => $p['pneus'][0]);
        $this->assertSame(['Veículo fora desta filial, posição 1E; situação: estoque', null], [$achados['posicao_sem_montado']['detalhe'], $achados['posicao_sem_montado']['correcao']]);
        $this->assertNull($achados['montado_sem_posicao']['correcao']);
        $this->assertStringNotContainsString('VEI-A', json_encode($achados));
        $this->corrigir($marcar, 'posicao_sem_montado')->assertSessionHas('error');
        $this->corrigir($refazer, 'montado_sem_posicao')->assertSessionHas('error');
        $this->assertSame(['estoque', 'montado'], [$marcar->fresh()->situacao, $refazer->fresh()->situacao]);

        $this->naFilial(null);
        $this->corrigir($marcar, 'posicao_sem_montado')->assertSessionHas('success');
        $this->corrigir($refazer, 'montado_sem_posicao')->assertSessionHas('success', 'Correção feita: Montar de novo em VEI-A, posição 1D.');
    }

    public function test_alertas_da_filial_e_avisos_da_empresa_inteira(): void
    {
        PneuRegraMedida::create(['company_id' => $this->empresa->id, 'medida' => self::MEDIDA, 'medida_chave' => self::chave(), 'estoque_minimo' => 5]);
        foreach (['GASTO-A' => [$this->a, $this->veiculoA], 'GASTO-B' => [$this->b, $this->veiculoB]] as $numero => [$filial, $veiculo]) {
            $pneu = $this->pneu($numero, $filial);
            $this->operacoes->montar($veiculo, $pneu->id, '1E', now()->toDateString(), 100, null);
            $this->operacoes->inspecionar($pneu, ['data' => now()->toDateString(), 'sulco_mm' => 1], null);
        }
        $lista = fn (array $filtros = []) => collect($this->props('admin.frota.pneus.alertas.index', $filtros)['alertas']['data'])->pluck('numero_fogo', 'tipo')->all();

        $this->naFilial($this->a);
        $this->assertSame(['Sulco baixo' => 'GASTO-A'], $lista(['severidade' => 'critico']));
        $this->assertSame(['critico' => 1], $this->props('admin.frota.pneus.alertas.index')['totais']['severidade']);
        $this->assertSame(1, $this->props('admin.frota.pneus.index')['resumo']['alertas']);
        $daB = PneuAlerta::where('tipo', 'sulco')->whereHas('pneu', fn ($q) => $q->where('numero_fogo', 'GASTO-B'))->sole();
        $this->post(route('admin.frota.pneus.alertas.reconhecer'), ['ids' => [$daB->id]])->assertSessionHas('error');
        $this->assertNull($daB->fresh()->reconhecido_em);

        // "Avaliar agora" e o e-mail continuam cuidando da empresa inteira, mesmo com filial ativa.
        PneuAlerta::withoutGlobalScopes()->delete();
        $this->post(route('admin.frota.pneus.alertas.avaliar'))->assertSessionHas('success');
        DB::table('pneu_inspecoes')->update(['sulco_mm' => 9]);
        $this->post(route('admin.frota.pneus.alertas.avaliar'))->assertSessionHas('success');
        $this->assertSame(0, PneuAlerta::whereNull('resolvido_em')->where('tipo', 'sulco')->count(), 'resolve também os da outra filial');
        DB::table('pneu_inspecoes')->update(['sulco_mm' => 1]);
        $this->post(route('admin.frota.pneus.alertas.avaliar'))->assertSessionHas('success');
        $email = implode("\n", app(AvisosPneus::class)->linhas(app(AvisosPneus::class)->pendentes($this->empresa->id)));
        foreach (['GASTO-A, VEI-A', 'GASTO-B, VEI-B', 'Estoque: Saldo de 0'] as $trecho) {
            $this->assertStringContainsString($trecho, $email);
        }

        // O estoque mínimo é da empresa, e por isso o alerta dele só aparece na visão da empresa.
        $this->naFilial(null);
        $this->assertSame(3, $this->props('admin.frota.pneus.alertas.index', ['severidade' => 'critico'])['alertas']['total']);
    }

    public function test_painel_da_filial_bate_com_as_listas_que_abre(): void
    {
        PneuRegraMedida::create(['company_id' => $this->empresa->id, 'medida' => self::MEDIDA, 'medida_chave' => self::chave(), 'estoque_minimo' => 5]);
        PneuRegraMedida::create(['company_id' => $this->empresa->id, 'medida' => '225/75 R16', 'medida_chave' => '225/75R16', 'estoque_minimo' => 2]);
        foreach (['A' => [$this->a, $this->veiculoA], 'B' => [$this->b, $this->veiculoB]] as $letra => [$filial, $veiculo]) {
            $pneu = $this->pneu("GASTO-{$letra}", $filial);
            $this->operacoes->montar($veiculo, $pneu->id, '1E', now()->toDateString(), 100, null);
            $this->operacoes->inspecionar($pneu, ['data' => now()->toDateString(), 'sulco_mm' => 1], null);
        }
        $this->pneu('ESTOQUE-A', $this->a);
        $this->pneu('ESTOQUE-B1', $this->b);
        $this->pneu('ESTOQUE-B2', $this->b);
        $this->pneu('ESTOQUE-SEM', null);
        app(AvaliadorPneus::class)->avaliar($this->empresa->id);

        $this->naFilial($this->a);
        $painel = $this->props('admin.frota.pneus.painel');
        $this->assertEquals(['montado' => 1, 'estoque' => 1], $painel['estados']);
        foreach ($painel['alertas'] as $linha) {
            foreach (['critico', 'atencao', 'informativo'] as $s) {
                $this->assertSame($linha[$s], $this->props('admin.frota.pneus.alertas.index', ['tipo' => $linha['tipo'], 'severidade' => $s])['alertas']['total'], "{$linha['tipo']} {$s}");
            }
        }
        $this->assertSame(1, collect($painel['alertas'])->firstWhere('tipo', 'sulco')['critico']);
        $this->assertSame([['id' => $this->veiculoA->id, 'prefixo' => 'VEI-A', 'critico' => 1, 'atencao' => 0]], $painel['veiculos']);
        // O mínimo vale para a soma das filiais; comparar com o saldo de uma só daria alarme falso.
        $this->assertSame([['medida' => self::MEDIDA, 'saldo' => 1, 'minimo' => null]], $painel['estoque']);
        $this->assertSame(1, $this->props('admin.frota.pneus.index', ['situacao' => 'estoque', 'medida' => self::MEDIDA])['pneus']['total']);
        $this->assertSame(['VEI-A'], array_column($painel['posicoes_vazias']['veiculos'], 'prefixo'));

        $this->naFilial(null);
        $this->assertSame([[self::MEDIDA, 4, 5], ['225/75 R16', 0, 2]], collect($this->props('admin.frota.pneus.painel')['estoque'])->sortByDesc('saldo')->map(fn ($e) => array_values($e))->values()->all());
    }

    /** O veículo do alerta pode ser de outra filial: ele sai da lista, mas não pode tirar o lugar de um da filial. */
    public function test_painel_nao_perde_veiculo_da_filial_por_causa_dos_de_outra(): void
    {
        $modelo = ['company_id' => $this->empresa->id, 'severidade' => 'critico', 'mensagem' => 'Teste', 'aberto_em' => now()];
        foreach (range(1, 16) as $i) {
            $fora = $this->criarVeiculo($this->empresa, ['obra_id' => $this->b->id]);
            foreach (['sulco', 'pressao'] as $tipo) {
                PneuAlerta::create($modelo + ['tipo' => $tipo, 'pneu_id' => $this->pneu("{$tipo}{$i}", $this->a)->id, 'veiculo_id' => $fora->id]);
            }
        }
        PneuAlerta::create($modelo + ['tipo' => 'sulco', 'pneu_id' => $this->pneu('DELA', $this->a)->id, 'veiculo_id' => $this->veiculoA->id]);
        $this->naFilial($this->a);
        $this->assertSame(['VEI-A'], array_column($this->props('admin.frota.pneus.painel')['veiculos'], 'prefixo'));
    }

    public function test_indicadores_e_planilha_calculam_so_os_pneus_da_filial(): void
    {
        // Os dois rodaram nos dois veículos: 1.000 km no da filial A e 3.000 km no da B.
        foreach (['PNEU-A' => [$this->a, 'Marca A', 400], 'PNEU-B' => [$this->b, 'Marca B', 900], 'PNEU-SEM' => [null, 'Marca C', 500]] as $numero => [$filial, $marca, $valor]) {
            $pneu = $this->pneu($numero, $filial, ['marca' => $marca, 'valor_compra' => $valor]);
            foreach ([[$this->veiculoA, 1000], [$this->veiculoB, 3000]] as $i => [$veiculo, $km]) {
                foreach (['montagem' => 0, 'desmontagem' => $km] as $tipo => $medicao) {
                    PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $pneu->id, 'tipo' => $tipo, 'veiculo_id' => $veiculo->id, 'medicao' => $medicao, 'medicao_tipo' => 'km', 'data' => '2026-1'.$i.'-01']);
                }
            }
            PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => $pneu->id, 'tipo' => 'conserto', 'valor' => 0, 'data' => now()->toDateString()]);
        }
        $veiculoC = $this->criarVeiculo($this->empresa, ['prefixo' => 'VEI-C', 'obra_id' => $this->b->id]);
        foreach (['montagem' => 0, 'desmontagem' => 1000] as $tipo => $medicao) {
            PneuMovimentacao::create(['company_id' => $this->empresa->id, 'pneu_id' => Pneu::where('numero_fogo', 'PNEU-A')->sole()->id, 'tipo' => $tipo, 'veiculo_id' => $veiculoC->id, 'medicao' => $medicao, 'medicao_tipo' => 'km', 'data' => '2026-12-01']);
        }
        $tela = fn (array $filtros = []) => $this->props('admin.frota.pneus.indicadores.index', $filtros);

        $this->naFilial($this->a);
        $dados = $tela();
        $this->assertSame([['Marca A'], ['Marca A'], 1, 1], [array_column($dados['linhas']['data'], 'nome'), $dados['opcoes']['marcas'], $dados['base']['total'], $dados['periodo']['consertos']['quantidade']]);
        // O que o pneu rodou fora continua no custo dele, somado em uma linha só, sem o nome dos veículos.
        $this->assertSame([['VEI-A', 80, 1000], ['Veículos fora desta filial', 320, 4000]],
            array_map(fn ($l) => [$l['nome'], (int) $l['custo'], $l['rodado']], $tela(['agrupar' => 'veiculo', 'ordenar' => 'nome'])['linhas']['data']));
        $planilha = $this->get(route('admin.frota.pneus.indicadores.exportar', ['agrupar' => 'pneu']))->assertOk()->streamedContent();
        $this->assertStringContainsString('PNEU-A', $planilha);
        $this->assertStringContainsString('Filial;"Filial A"', $planilha);
        foreach (['PNEU-B', 'PNEU-SEM'] as $fora) {
            $this->assertStringNotContainsString($fora, $planilha);
        }

        $this->naFilial(null);
        $this->assertSame([3, ['Marca A', 'Marca B', 'Marca C']], [$tela()['base']['total'], $tela()['opcoes']['marcas']]);
        $this->assertSame(['VEI-A', 'VEI-B', 'VEI-C'], array_column($tela(['agrupar' => 'veiculo', 'ordenar' => 'nome'])['linhas']['data'], 'nome'));
    }

    private function naFilial(?Obra $filial): void
    {
        if ($filial) {
            auth()->user()->obras()->syncWithoutDetaching([$filial->id]);
        }
        $this->withSession(['current_company_id' => $this->empresa->id, 'current_obra_id' => $filial?->id]);
    }

    private function corrigir(Pneu $pneu, string $tipo)
    {
        return $this->post(route('admin.frota.pneus.diagnostico.corrigir', $pneu->id), ['tipo' => $tipo, 'motivo' => 'Conferido no pátio']);
    }

    /** @return list<string> tipo e número de cada problema que a tela mostra */
    private function problemas(): array
    {
        return collect($this->props('admin.frota.pneus.diagnostico.index')['problemas'])
            ->flatMap(fn ($p) => array_map(fn ($a) => "{$p['tipo']}:{$a['numero_fogo']}", $p['pneus']))->all();
    }

    /** @return list<string> */
    private function numerosDoRegistro(array $filtros = []): array
    {
        return collect($this->props('admin.frota.pneus.registro.index', $filtros)['operacoes']['data'])->flatMap(fn ($o) => array_column($o['pneus'], 'numero'))->all();
    }

    private function props(string $rota, array $parametros = []): array
    {
        $dados = [];
        $this->get(route($rota, $parametros))->assertOk()->assertInertia(function (AssertableInertia $p) use (&$dados) {
            $dados = $p->toArray()['props'];
        });

        return $dados;
    }

    private static function chave(): string
    {
        return \App\Services\Frota\Pneus\RegrasPneus::chave(self::MEDIDA);
    }

    private function pneu(string $numero, ?Obra $filial, array $extra = []): Pneu
    {
        return Pneu::create($extra + ['company_id' => $this->empresa->id, 'obra_id' => $filial?->id, 'numero_fogo' => $numero, 'medida' => self::MEDIDA, 'dot' => '0126', 'situacao' => 'estoque', 'vida_atual' => 0]);
    }
}
