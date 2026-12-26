<?php

namespace Tests\Feature\Erros;

use App\Models\Company;
use App\Models\User;
use App\Services\Erros\RegistroErros;
use App\Services\Saude\PainelSaude;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Frota\AdminFrotaTestCase;

class RegistroErrosTest extends AdminFrotaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-28 15:00:00');
        config(['erros.ativo' => true]);
        Route::middleware(['web'])->get('/teste-erro/{id}', function (string $id) {
            throw new \RuntimeException("Falha no registro {$id} de maria@exemplo.test");
        });
        Route::middleware(['web'])->get('/teste-log', function () {
            Log::error('Erro ao listar', ['msg' => 'CPF 123.456.789-01 inválido', 'file' => base_path('app/X.php'), 'line' => 7, 'cpf' => '12345678901']);
            abort(503);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_excecao_do_servidor_agrupa_e_guarda_quem_e_onde_sem_dado_pessoal(): void
    {
        [$empresa, $usuario] = $this->pessoa();
        $this->comContexto($usuario, $empresa)->get('/teste-erro/10', ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/141.0 Mobile'])->assertStatus(500);
        $this->comContexto($usuario, $empresa)->get('/teste-erro/20')->assertStatus(500);

        $erro = $this->unico();
        $this->assertSame(2, (int) $erro->total);
        $this->assertSame(['servidor', 'RuntimeException', '/teste-erro/{id}'], [$erro->origem, $erro->tipo, $erro->tela]);
        $this->assertSame('Falha no registro 10 de [e-mail]', $erro->mensagem);
        $this->assertStringStartsWith('tests/Feature/Erros/RegistroErrosTest.php:', $erro->arquivo);
        $this->assertStringNotContainsString('maria', json_encode($erro));

        $o = DB::table('sistema_erro_ocorrencias')->orderBy('id')->first();
        $this->assertSame([$empresa->id, $usuario->id, 'GET', 'Chrome 141, Android'], [(int) $o->company_id, (int) $o->user_id, $o->metodo, $o->aparelho]);
    }

    public function test_falha_tratada_que_so_ia_para_o_log_tambem_aparece(): void
    {
        $this->get('/teste-log')->assertStatus(503);
        $erro = $this->unico();
        $this->assertSame('Erro ao listar: CPF # inválido', $erro->mensagem);
        $this->assertSame('app/X.php:7', $erro->arquivo);
        $this->assertStringNotContainsString('12345678901', json_encode($erro));
    }

    public function test_recusas_normais_nao_sao_erros(): void
    {
        $this->get('/pagina-que-nao-existe')->assertNotFound();
        $this->get('/admin/configuracao/erros');
        Log::warning('aviso');
        $this->assertSame(0, DB::table('sistema_erros')->count());
    }

    public function test_erro_de_banco_nao_guarda_os_valores(): void
    {
        try {
            DB::table('companies')->insert(['nao_existe' => 'Maria da Silva']);
        } catch (\Throwable $e) {
            report($e);
        }
        $this->assertStringNotContainsString('Maria', json_encode($this->unico()));
    }

    public function test_falha_ao_registrar_nao_derruba_nem_entra_em_laco(): void
    {
        Schema::drop('sistema_erro_ocorrencias');
        Schema::drop('sistema_erros');
        $this->get('/teste-erro/1')->assertStatus(500);
        $this->get('/teste-log')->assertStatus(503);
    }

    public function test_serie_conta_no_total_sem_encher_o_banco(): void
    {
        for ($i = 0; $i < 30; $i++) {
            report(new \RuntimeException('repetido'));
        }
        $this->assertSame(30, (int) $this->unico()->total);
        $this->assertSame(20, DB::table('sistema_erro_ocorrencias')->count());

        for ($m = 1; $m <= 3; $m++) {
            Carbon::setTestNow(now()->addMinutes(2));
            for ($i = 0; $i < 20; $i++) {
                report(new \RuntimeException('repetido'));
            }
        }
        // Mesma linha do teste em outro ponto é outro erro; juntos, cada um respeita o teto.
        $this->assertLessThanOrEqual(50, DB::table('sistema_erro_ocorrencias')->selectRaw('count(*) n')->groupBy('erro_id')->get()->max('n'));
    }

    public function test_navegador_envia_erro_uma_vez_e_exige_login(): void
    {
        [$empresa, $usuario] = $this->pessoa('motorista');
        $item = $this->item(['usuario' => $usuario->id, 'empresa' => $empresa->id]);
        $this->postJson('/registro-erros', ['erros' => [$item]])->assertUnauthorized();

        foreach ([1, 2] as $_) {
            $this->comContexto($usuario, $empresa)->postJson('/registro-erros', ['erros' => [$item]])->assertNoContent();
        }
        $erro = $this->unico();
        $this->assertSame(['mobile', 'TypeError', '/mobile/veiculos/#', 1], [$erro->origem, $erro->tipo, $erro->tela, (int) $erro->total]);
        $o = DB::table('sistema_erro_ocorrencias')->sole();
        $this->assertSame([$empresa->id, $usuario->id, 1], [(int) $o->company_id, (int) $o->user_id, (int) $o->sem_rede]);
        $this->assertSame('2026-12-27 10:00:00', $o->ocorrido_em);
        $this->assertSame(0, DB::table('audit_logs')->where('module', 'requests')->count());
    }

    public function test_navegador_nao_atribui_erro_de_outra_pessoa_nem_de_outra_empresa(): void
    {
        [$empresa, $usuario] = $this->pessoa();
        $vizinha = $this->criarEmpresa('Vizinha');
        $this->comContexto($usuario, $empresa)->postJson('/registro-erros', ['erros' => [
            $this->item(['usuario' => $usuario->id + 999, 'empresa' => $empresa->id]),
            $this->item(['usuario' => $usuario->id, 'empresa' => $vizinha->id]),
        ]])->assertNoContent();

        $o = DB::table('sistema_erro_ocorrencias')->orderBy('id')->get();
        $this->assertNull($o[0]->user_id);
        $this->assertNull($o[0]->company_id);
        $this->assertSame($usuario->id, (int) $o[1]->user_id);
        $this->assertNull($o[1]->company_id);
    }

    public function test_navegador_recusa_formato_invalido_e_corrige_relogio(): void
    {
        [$empresa, $usuario] = $this->pessoa();
        $this->comContexto($usuario, $empresa);
        $this->postJson('/registro-erros', ['erros' => []])->assertUnprocessable();
        $this->postJson('/registro-erros', ['erros' => [$this->item(['origem' => 'servidor'])]])->assertUnprocessable();
        $this->postJson('/registro-erros', ['erros' => array_fill(0, 21, $this->item())])->assertUnprocessable();

        $this->postJson('/registro-erros', ['erros' => [$this->item(['ocorrido_em' => '2031-01-01T00:00:00Z'])]])->assertNoContent();
        $this->assertSame('2026-12-28 15:00:00', $this->unico()->ultimo_em);
    }

    public function test_resolvido_reabre_so_com_erro_mais_novo(): void
    {
        [$empresa, $master] = $this->pessoa('super_admin');
        $this->permitir($master, $empresa);
        $this->comContexto($master, $empresa)->postJson('/registro-erros', ['erros' => [$this->item()]])->assertNoContent();
        $id = $this->unico()->id;

        $this->put(route('admin.erros.situacao', $id), ['situacao' => 'resolvido'])->assertRedirect();
        $this->assertSame(['resolvido', $master->id], [$this->unico()->situacao, (int) $this->unico()->resolvido_por]);

        // Aconteceu antes da correção, mas o celular só enviou agora.
        $this->postJson('/registro-erros', ['erros' => [$this->item(['ocorrido_em' => '2026-12-28T14:00:00Z'])]])->assertNoContent();
        $this->assertSame('resolvido', $this->unico()->situacao);

        Carbon::setTestNow('2026-12-28 16:00:00');
        $this->postJson('/registro-erros', ['erros' => [$this->item(['ocorrido_em' => '2026-12-28T15:30:00Z'])]])->assertNoContent();
        $this->assertSame('aberto', $this->unico()->situacao);
        $this->assertNotNull($this->unico()->reaberto_em);
    }

    public function test_telas_so_para_o_master_com_permissao(): void
    {
        report(new \RuntimeException('um erro'));
        $id = $this->unico()->id;
        foreach (['admin' => 403, 'super_admin' => 200] as $tipo => $esperado) {
            [$empresa, $usuario] = $this->pessoa($tipo);
            $this->comContexto($usuario, $empresa)->get(route('admin.erros.index'))->assertForbidden();
            $this->permitir($usuario, $empresa);
            $this->get(route('admin.erros.index'))->assertStatus($esperado);
            $this->get(route('admin.erros.show', $id))->assertStatus($esperado);
            $this->put(route('admin.erros.situacao', $id), ['situacao' => 'resolvido'])->assertStatus($esperado === 200 ? 302 : 403);
        }
        $this->get(route('admin.erros.show', 999999))->assertNotFound();
        $this->put(route('admin.erros.situacao', 999999), ['situacao' => 'aberto'])->assertNotFound();
    }

    public function test_filtros_da_lista(): void
    {
        [$empresa, $master] = $this->pessoa('super_admin');
        $this->permitir($master, $empresa);
        report(new \RuntimeException('no servidor 100%'));
        $this->comContexto($master, $empresa)->postJson('/registro-erros', ['erros' => [$this->item(['usuario' => $master->id, 'empresa' => $empresa->id])]]);

        foreach ([[[], 2], [['origem' => 'mobile'], 1], [['empresa' => $empresa->id], 1], [['busca' => '100%'], 1], [['busca' => '%'], 1], [['busca' => 'nada disso'], 0], [['situacao' => 'resolvido'], 0]] as [$filtro, $quantos]) {
            $this->get(route('admin.erros.index', $filtro))
                ->assertInertia(fn ($p) => $p->component('Admin/Erros/Index')->has('erros.data', $quantos)->where('abertos', 2));
        }
        $this->get(route('admin.erros.show', DB::table('sistema_erros')->where('origem', 'mobile')->value('id')))
            ->assertInertia(fn ($p) => $p->component('Admin/Erros/Show')->missing('erro.assinatura')
                ->where('ocorrencias.0.empresa', $empresa->name)->where('ocorrencias.0.usuario', $master->name)
                ->where('ocorrencias.0.ocorrido_em', '27/12/2026 07:00'));
    }

    public function test_limpeza_respeita_o_prazo(): void
    {
        Carbon::setTestNow('2026-09-01 12:00:00');
        report(new \RuntimeException('antigo'));
        Carbon::setTestNow('2026-12-28 15:00:00');
        report(new \RuntimeException('novo'));
        $this->artisan('erros:limpar')->assertSuccessful();
        $this->assertSame('novo', $this->unico()->mensagem);
        $this->assertSame(1, DB::table('sistema_erro_ocorrencias')->count());
    }

    public function test_painel_de_saude_mostra_os_erros(): void
    {
        $item = fn () => collect(app(PainelSaude::class)->verificar())->firstWhere('id', 'erros')['situacao'];
        $this->assertSame('ok', $item());
        report(new \RuntimeException('um'));
        $this->assertSame('atencao', $item());
        config(['erros.critico_por_hora' => 1]);
        $this->assertSame('critico', $item());
        DB::table('sistema_erros')->update(['situacao' => 'resolvido']);
        $this->assertSame('ok', $item());
    }

    public function test_aparelho(): void
    {
        $this->assertSame('Safari 18, iOS', RegistroErros::aparelho('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605 Version/18.0 Mobile Safari/604.1'));
        $this->assertSame('Edge 141, Windows', RegistroErros::aparelho('Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36 Edg/141.0'));
        $this->assertNull(RegistroErros::aparelho(null));
    }

    /** @return array{0: Company, 1: User} */
    private function pessoa(string $tipo = 'admin'): array
    {
        $empresa = $this->criarEmpresa();

        return [$empresa, $this->criarUsuario($empresa, $tipo)];
    }

    private function permitir(User $usuario, Company $empresa): void
    {
        DB::table('module_permissions')->insert(['company_id' => $empresa->id, 'user_id' => $usuario->id,
            'module_id' => DB::table('modules')->where('slug', 'sistema.erros')->value('id'), 'can_list' => 1, 'can_view' => 1, 'can_edit' => 1]);
    }

    private function item(array $mudancas = []): array
    {
        return $mudancas + ['id' => (string) Str::uuid(), 'origem' => 'mobile', 'tipo' => 'TypeError', 'mensagem' => "Cannot read properties of undefined (reading 'id')",
            'tela' => '/mobile/veiculos/55?x=1', 'pilha' => 'at f (https://a.test/build/assets/a.js:1:2)', 'ocorrido_em' => '2026-12-27T10:00:00Z', 'sem_rede' => true];
    }

    private function unico(): object
    {
        return DB::table('sistema_erros')->sole();
    }
}
