<?php

namespace Tests\Feature\Frota;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\PneuAlertaEnvio;
use App\Models\Frota\PneuInspecao;
use App\Models\Frota\PneuMontagemAtiva;
use App\Models\Frota\PneuRegraMedida;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\User;
use App\Services\Frota\CalculadorCpkPneu;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/** Todas as ações em todas as situações do pneu, pelas telas. No CI roda em SQLite e em MySQL. */
class PneuCicloDeVidaTest extends AdminFrotaTestCase
{
    private const TABELAS = ['pneus', 'pneu_movimentacoes', 'pneu_inspecoes', 'pneu_montagens_ativas', 'pneu_operacoes', 'pneu_operacao_itens',
        'pneu_alertas', 'pneu_alerta_envios', 'pneu_politicas', 'pneu_regras_medida'];

    private const ACOES = ['montar', 'rodiziar', 'desmontar:estoque', 'desmontar:conserto', 'desmontar:recapadora', 'entrar_na_troca',
        'sair_na_troca:estoque', 'sair_na_troca:conserto', 'sair_na_troca:recapadora', 'consertar', 'recapar', 'sucatear', 'inspecionar', 'excluir'];

    /** Situação => ação => [situação final, evento gravado]. Toda ação que não está aqui tem de ser recusada. */
    private const PERMITIDAS = [
        'estoque' => [
            'montar' => ['montado', 'montagem'], 'entrar_na_troca' => ['montado', 'montagem'],
            'sucatear' => ['sucata', 'sucateamento'], 'inspecionar' => ['estoque', null],
        ],
        'montado' => [
            'rodiziar' => ['montado', 'rodizio'], 'inspecionar' => ['montado', null],
            'desmontar:estoque' => ['estoque', 'desmontagem'], 'desmontar:conserto' => ['conserto', 'desmontagem'], 'desmontar:recapadora' => ['recapadora', 'desmontagem'],
            'sair_na_troca:estoque' => ['estoque', 'desmontagem'], 'sair_na_troca:conserto' => ['conserto', 'desmontagem'], 'sair_na_troca:recapadora' => ['recapadora', 'desmontagem'],
        ],
        'conserto'   => ['consertar' => ['estoque', 'conserto'], 'sucatear' => ['sucata', 'sucateamento'], 'inspecionar' => ['conserto', null]],
        'recapadora' => ['recapar' => ['estoque', 'recapagem'], 'sucatear' => ['sucata', 'sucateamento'], 'inspecionar' => ['recapadora', null]],
        'sucata'     => [],
    ];

    private Company $empresa;
    private bool $falhar = false;
    private int $serie = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = $this->criarEmpresa('Empresa Alfa');
        CompanyContext::set($this->empresa);
        $this->comContexto($this->usuario(['list', 'view', 'create', 'edit', 'delete']), $this->empresa);
    }

    public static function situacoes(): array
    {
        return array_combine($s = array_keys(self::PERMITIDAS), array_map(fn ($x) => [$x], $s));
    }

    #[DataProvider('situacoes')]
    public function test_cada_acao_muda_a_situacao_prevista_ou_e_recusada_sem_deixar_rastro(string $situacao): void
    {
        // A falha acontece depois de o evento ter sido gravado: tudo tem de ser desfeito.
        $falha = fn () => $this->falhar ? throw new DomainException('Falha simulada') : null;
        Pneu::updating($falha);
        PneuMontagemAtiva::updating($falha);
        PneuInspecao::created($falha);

        foreach (self::ACOES as $acao) {
            [$pneu, $veiculo] = $this->pneuEm($situacao);
            $agir = $this->preparar($acao, $pneu, $veiculo);
            $antes = $this->retrato();
            $caso = "{$acao} com o pneu em {$situacao}";

            if (! $prevista = self::PERMITIDAS[$situacao][$acao] ?? null) {
                $agir()->assertSessionHas('error');
                $this->assertSame($antes, $this->retrato(), "Recusar {$caso} não pode mudar nada.");
                continue;
            }
            $this->falhar = true;
            $agir()->assertSessionHas('error', 'Falha simulada');
            $this->falhar = false;
            $this->assertSame($antes, $this->retrato(), "A falha ao {$caso} deixou dados pela metade.");

            $eventos = $pneu->movimentacoes()->count();
            $agir()->assertSessionHasNoErrors()->assertSessionHas('success');
            [$final, $evento] = $prevista;
            $this->assertSame($final, $pneu->fresh()->situacao, $caso);
            $this->assertSame($final === 'montado', PneuMontagemAtiva::where('pneu_id', $pneu->id)->exists(), $caso);
            $this->assertSame($eventos + ($evento ? 1 : 0), $pneu->movimentacoes()->count(), $caso);
            if ($evento) {
                $this->assertSame($evento, $pneu->movimentacoes()->latest('id')->first()->tipo, $caso);
            }
            $this->assertCount(count($antes['pneu_operacoes']) + 1, DB::table('pneu_operacoes')->get(), $caso);
        }
        $this->assertSame([], app(DiagnosticoPneus::class)->listar($this->empresa->id)->all());
    }

    public function test_so_o_pneu_sem_historico_pode_ser_excluido(): void
    {
        $pneu = $this->cadastrar();
        $this->delete(route('admin.frota.pneus.destroy', $pneu))->assertSessionHas('success');
        $this->assertSoftDeleted($pneu);
    }

    /** O caminho inteiro de um pneu, com o custo e a rodagem conferidos à mão. */
    public function test_vida_completa_com_custo_e_rodagem_conferidos(): void
    {
        [$um, $dois] = [$this->veiculo(), $this->veiculo()];
        $pneu = $this->cadastrar(['valor_compra' => 1200]);
        $substituto = $this->cadastrar(['valor_compra' => 1000]);
        $veiculo = fn (Veiculo $v, string $acao, array $dados) => $this->post(route("admin.frota.veiculos.pneus.{$acao}", $v), $dados)->assertSessionHas('success');
        $ficha = fn (string $acao, array $dados) => $this->post(route("admin.frota.pneus.{$acao}", $pneu), $dados)->assertSessionHas('success');

        $veiculo($um, 'montar', ['pneu_id' => $pneu->id, 'posicao' => '1E', 'data' => '2026-01-10', 'medicao' => 10000]);
        $veiculo($um, 'rodiziar', ['pneu_id' => $pneu->id, 'nova_posicao' => '1D', 'data' => '2026-02-10', 'medicao' => 15000]);
        $veiculo($um, 'desmontar', ['pneu_id' => $pneu->id, 'data' => '2026-03-10', 'medicao' => 20000, 'destino' => 'conserto']);
        $ficha('consertar', ['data' => '2026-03-12', 'valor' => 150]);
        $veiculo($um, 'montar', ['pneu_id' => $pneu->id, 'posicao' => '2E', 'data' => '2026-03-15', 'medicao' => 20000]);
        $veiculo($um, 'trocar', ['pneu_id' => $substituto->id, 'posicao' => '2E', 'data' => '2026-06-15', 'medicao' => 32000, 'destino' => 'recapadora']);
        $this->assertSame([[$pneu->id, 'desmontagem', 32000, '2E'], [$substituto->id, 'montagem', 32000, '2E']],
            DB::table('pneu_movimentacoes')->where('data', 'like', '2026-06-15%')->orderBy('id')->get()->map(fn ($m) => [(int) $m->pneu_id, $m->tipo, (int) $m->medicao, $m->posicao])->all());
        $ficha('recapar', ['data' => '2026-06-20', 'valor' => 480]);
        $this->assertSame([1, 'estoque'], [$pneu->fresh()->vida_atual, $pneu->fresh()->situacao]);
        $veiculo($dois, 'montar', ['pneu_id' => $pneu->id, 'posicao' => '1E', 'data' => '2026-07-01', 'medicao' => 5000]);
        $veiculo($dois, 'desmontar', ['pneu_id' => $pneu->id, 'data' => '2026-08-01', 'medicao' => 8000]);
        $ficha('sucatear', ['data' => '2026-08-02', 'observacao' => 'Carcaça trincada']);

        // Compra 1.200 + conserto 150 + recapagem 480; rodou 10.000 + 12.000 + 3.000 km.
        $cpk = app(CalculadorCpkPneu::class)->calcular($pneu->fresh());
        $this->assertSame([1200.0, 150.0, 480.0, 1830.0, 25000, 0.0732, false, []],
            [$cpk['custo_compra'], $cpk['custo_consertos'], $cpk['custo_recapagens'], $cpk['custo_total'], $cpk['rodado'], $cpk['cpk'], $cpk['parcial'], $cpk['problemas']]);
        $this->assertSame([], app(DiagnosticoPneus::class)->listar($this->empresa->id)->all());
    }

    /** As rotas saem do próprio sistema: uma ação nova sem proteção derruba este teste. */
    public function test_leitura_nao_altera_nada_e_exclusao_exige_permissao_propria(): void
    {
        [$pneu, $veiculo] = $this->pneuEm('montado');
        $novo = $this->cadastrar();
        $rotas = $this->rotasDeEscrita($pneu, $veiculo, $this->empresa);
        $antes = $this->retrato();

        $this->comContexto($this->usuario(['list', 'view']), $this->empresa);
        foreach ($rotas as [$metodo, $nome, $url]) {
            $this->assertSame(403, $this->call($metodo, $url, $this->dados($novo))->status(), "Perfil de leitura em {$metodo} {$nome}");
        }
        $this->comContexto($this->usuario(['list', 'view', 'create', 'edit']), $this->empresa);
        $this->delete(route('admin.frota.pneus.destroy', $novo))->assertForbidden();
        $this->assertSame($antes, $this->retrato());
    }

    public function test_ids_de_outra_empresa_nao_mudam_nada(): void
    {
        [$proprio, $veiculo] = $this->pneuEm('montado');
        $beta = $this->criarEmpresa('Empresa Beta');
        $veiculoBeta = $this->criarVeiculo($beta, ['config_pneus' => 'passeio_4x2']);
        $pneuBeta = Pneu::withoutGlobalScopes()->create(['company_id' => $beta->id, 'numero_fogo' => 'BETA', 'medida' => '225/75 R16', 'situacao' => 'estoque', 'vida_atual' => 0]);
        $rotas = array_filter($this->rotasDeEscrita($pneuBeta, $veiculoBeta, $beta), fn ($r) => $r[3]);
        $antes = $this->retrato();

        // O endereço é de outra empresa.
        foreach ($rotas as [$metodo, $nome, $url]) {
            $resposta = $this->call($metodo, $url, $this->dados($pneuBeta));
            $this->assertTrue($resposta->status() === 404 || ($resposta->status() === 302 && session()->has('error')), "{$metodo} {$nome} respondeu {$resposta->status()}");
            session()->forget('error');
        }
        // O endereço é da empresa, mas o pneu enviado no formulário não.
        foreach (['montar', 'desmontar', 'rodiziar', 'trocar'] as $acao) {
            $this->post(route("admin.frota.veiculos.pneus.{$acao}", $veiculo), $this->dados($pneuBeta))->assertNotFound();
        }
        $this->assertSame($antes, $this->retrato());
        $this->assertSame('montado', $proprio->fresh()->situacao);
    }

    /** @return array{0: Pneu, 1: Veiculo} pneu com histórico, levado à situação pelas próprias telas */
    private function pneuEm(string $situacao): array
    {
        [$pneu, $veiculo] = [$this->cadastrar(), $this->veiculo()];
        $this->preparar('montar', $pneu, $veiculo)()->assertSessionHas('success');
        if ($situacao !== 'montado') {
            $this->preparar('desmontar:'.($situacao === 'sucata' ? 'estoque' : $situacao), $pneu, $veiculo)()->assertSessionHas('success');
        }
        if ($situacao === 'sucata') {
            $this->preparar('sucatear', $pneu, $veiculo)()->assertSessionHas('success');
        }
        $this->assertSame($situacao, $pneu->fresh()->situacao);

        return [$pneu, $veiculo];
    }

    /** Deixa pronto o que a ação precisa e devolve a requisição, que pode ser repetida. */
    private function preparar(string $acao, Pneu $pneu, Veiculo $veiculo): callable
    {
        [$nome, $destino] = explode(':', $acao) + [1 => null];
        $dados = ['data' => '2026-12-01', 'pneu_id' => $pneu->id] + ($destino ? ['destino' => $destino] : []);
        $noVeiculo = fn (Veiculo $v, string $rota, array $extra) => fn (): TestResponse => $this->post(route("admin.frota.veiculos.pneus.{$rota}", $v), $extra + $dados);
        $naFicha = fn (string $rota, array $extra = []) => fn (): TestResponse => $this->post(route("admin.frota.pneus.{$rota}", $pneu), $extra + $dados);
        if ($nome === 'entrar_na_troca') {
            $outro = $this->veiculo();
            $this->preparar('montar', $this->cadastrar(), $outro)()->assertSessionHas('success');

            return $noVeiculo($outro, 'trocar', ['posicao' => '1E']);
        }

        return match ($nome) {
            'montar'        => $noVeiculo($veiculo, 'montar', ['posicao' => '1E', 'medicao' => 100]),
            'rodiziar'      => $noVeiculo($veiculo, 'rodiziar', ['nova_posicao' => '1D', 'medicao' => 200]),
            'desmontar'     => $noVeiculo($veiculo, 'desmontar', ['medicao' => 300]),
            'sair_na_troca' => $noVeiculo($veiculo, 'trocar', ['posicao' => '1E', 'medicao' => 300, 'pneu_id' => $this->cadastrar()->id]),
            'consertar', 'recapar' => $naFicha($nome, ['valor' => 100]),
            'sucatear'      => $naFicha($nome),
            'inspecionar'   => $naFicha($nome, ['sulco_mm' => 9, 'pressao_psi' => 80]),
            'excluir'       => fn (): TestResponse => $this->delete(route('admin.frota.pneus.destroy', $pneu)),
        };
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: bool}> método, nome, endereço e se o endereço aponta para um registro */
    private function rotasDeEscrita(Pneu $pneu, Veiculo $veiculo, Company $empresa): array
    {
        $ids = ['pneu' => $pneu->id, 'veiculo' => $veiculo->id, 'movimentacao' => $pneu->movimentacoes()->withoutGlobalScopes()->value('id') ?? 1,
            'envio' => PneuAlertaEnvio::withoutGlobalScopes()->create(['company_id' => $empresa->id, 'motivo' => 'novos', 'situacao' => 'falhou', 'tentativas' => 1, 'destinatarios' => ['qa@example.test'], 'alertas' => []])->id,
            'regra' => PneuRegraMedida::withoutGlobalScopes()->create(['company_id' => $empresa->id, 'medida' => '225/75 R16', 'medida_chave' => '225/75R16'])->id];
        $rotas = [];
        foreach (Route::getRoutes() as $rota) {
            $metodo = array_values(array_diff($rota->methods(), ['GET', 'HEAD', 'PATCH']))[0] ?? (in_array('PATCH', $rota->methods(), true) ? 'PATCH' : null);
            if ($metodo && preg_match('/^admin\.frota\.(veiculos\.)?pneus\./', (string) $rota->getName())) {
                $rotas[] = [$metodo, $rota->getName(), route($rota->getName(), array_intersect_key($ids, array_flip($rota->parameterNames()))), $rota->parameterNames() !== []];
            }
        }
        $this->assertGreaterThanOrEqual(18, count($rotas));

        return $rotas;
    }

    /** Dados que serviriam para qualquer uma das ações. */
    private function dados(Pneu $pneu): array
    {
        return ['pneu_id' => $pneu->id, 'numero_fogo' => 'INVASOR', 'posicao' => '1E', 'nova_posicao' => '1D', 'data' => '2026-12-01', 'medicao' => 500, 'medicao_tipo' => 'km',
            'motivo' => 'Tentativa', 'tipo' => 'montado_sem_posicao', 'config_pneus' => 'caminhao_toco', 'sulco_mm' => 1, 'medida' => '225/75 R16'];
    }

    /** Todas as linhas das tabelas de pneus, para provar que nada mudou. */
    private function retrato(): array
    {
        return array_combine(self::TABELAS, array_map(fn ($t) => DB::table($t)->orderBy('id')->get()->map(fn ($l) => (array) $l)->all(), self::TABELAS))
            + ['layouts' => DB::table('veiculos')->orderBy('id')->pluck('config_pneus', 'id')->all()];
    }

    private function cadastrar(array $dados = []): Pneu
    {
        $numero = 'CV-'.(++$this->serie);
        $this->post(route('admin.frota.pneus.store'), $dados + ['numero_fogo' => $numero, 'medida' => '225/75 R16'])->assertSessionHas('success');

        return Pneu::where('numero_fogo', $numero)->sole();
    }

    private function veiculo(): Veiculo
    {
        return $this->criarVeiculo($this->empresa, ['config_pneus' => 'passeio_4x2', 'prefixo' => 'CV-'.(++$this->serie), 'tipo_km' => true, 'tipo_hr' => false]);
    }

    private function usuario(array $habilidades): User
    {
        $usuario = $this->criarUsuario($this->empresa);
        foreach (['pneus', 'veiculos'] as $m) {
            $modulo = Module::firstOrCreate(['slug' => "frota.{$m}"], ['name' => $m, 'route_name' => "admin.frota.{$m}.index", 'is_active' => true]);
            $usuario->modulePermissions()->create(['company_id' => $this->empresa->id, 'module_id' => $modulo->id] + array_fill_keys(array_map(fn ($h) => "can_{$h}", $habilidades), true));
        }

        return $usuario;
    }
}
