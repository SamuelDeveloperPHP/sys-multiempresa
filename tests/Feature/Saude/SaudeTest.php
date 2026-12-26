<?php

namespace Tests\Feature\Saude;

use App\Services\Backup\ServicoBackup;
use App\Services\Saude\PainelSaude;
use App\Services\Saude\RegistroTarefas;
use App\Services\Saude\VigiaSaude;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as Tarefa;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Frota\AdminFrotaTestCase;

class SaudeTest extends AdminFrotaTestCase
{
    private const OUTBOX = 'romaneios:processar-outbox';

    private string $pasta;

    protected function setUp(): void
    {
        parent::setUp();
        // Pasta própria: a situação não pode depender de onde os testes rodam.
        $this->pasta = sys_get_temp_dir().'/saude-'.uniqid();
        foreach (['app/private', 'app/public', 'logs', 'framework/views'] as $sub) {
            File::ensureDirectoryExists("{$this->pasta}/{$sub}");
        }
        $this->app->useStoragePath($this->pasta);
        Carbon::setTestNow('2026-12-26 15:00:30');
        config(['mail.default' => 'array', 'backup.avisos_email' => ['ti@exemplo.test'], 'saude.disco_critico_mb' => 0, 'saude.disco_atencao_mb' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->pasta);
        parent::tearDown();
    }

    public function test_so_o_master_com_permissao_abre_a_tela(): void
    {
        $empresa = $this->criarEmpresa();
        $modulo = DB::table('modules')->where('route_name', 'admin.saude.index')->value('id');
        $this->assertNotNull($modulo);

        foreach (['admin' => 403, 'super_admin' => 200] as $tipo => $esperado) {
            $usuario = $this->criarUsuario($empresa, $tipo);
            $this->comContexto($usuario, $empresa)->get(route('admin.saude.index'))->assertForbidden();
            DB::table('module_permissions')->insert(['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo, 'can_list' => 1]);
            $resposta = $this->comContexto($usuario->fresh(), $empresa)->get(route('admin.saude.index'))->assertStatus($esperado);
        }
        $resposta->assertInertia(fn ($p) => $p->component('Admin/Saude/Index')->has('itens', 9)
            ->has('tarefas', count(app(Schedule::class)->events()))->where('geral', 'critico'));
    }

    public function test_eventos_do_agendador_viram_registro(): void
    {
        $tarefa = $this->tarefa(self::OUTBOX);
        event(new ScheduledTaskStarting($tarefa));
        $this->assertSame('Em andamento', $this->situacao(self::OUTBOX)['texto']);

        // Pulada por sobreposição: sem código de saída, não é falha.
        $tarefa->exitCode = null;
        event(new ScheduledTaskFinished($tarefa, 0));
        $this->assertNull($this->registro(self::OUTBOX)->ultima_falha);

        $tarefa->exitCode = 0;
        event(new ScheduledTaskFinished($tarefa, 1));
        $this->assertSame('Em dia', $this->situacao(self::OUTBOX)['texto']);

        Carbon::setTestNow(now()->addMinute());
        $tarefa->exitCode = 1;
        event(new ScheduledTaskStarting($tarefa));
        event(new ScheduledTaskFinished($tarefa, 1));
        $this->assertSame('Falhou na última vez', $this->situacao(self::OUTBOX)['texto']);
        $this->assertSame('atencao', $this->item('agendador')['situacao']);
    }

    public function test_tarefa_em_segundo_plano_so_conclui_no_fim_de_verdade(): void
    {
        $tarefa = $this->tarefa('frota:alertar-preventivas');
        $this->assertTrue($tarefa->runInBackground);
        $tarefa->exitCode = 0;
        event(new ScheduledTaskStarting($tarefa));
        event(new ScheduledTaskFinished($tarefa, 0));
        $this->assertNull($this->registro('frota:alertar-preventivas')->ultimo_sucesso);

        $tarefa->exitCode = 1;
        event(new ScheduledBackgroundTaskFinished($tarefa));
        $this->assertNotNull($this->registro('frota:alertar-preventivas')->ultima_falha);
    }

    public function test_tarefa_travada_guarda_o_inicio_e_vira_atencao(): void
    {
        $tarefa = $this->tarefa(self::OUTBOX);
        event(new ScheduledTaskStarting($tarefa));
        Carbon::setTestNow(now()->addMinutes(200));
        event(new ScheduledTaskStarting($tarefa));

        $this->assertSame('Começou e não terminou', $this->situacao(self::OUTBOX)['texto']);
    }

    public function test_tarefa_atrasada_e_a_que_nunca_rodou(): void
    {
        // Conhecida agora: o horário de hoje (08:00 de Brasília = 11:00 UTC) já tinha passado antes disso.
        app(RegistroTarefas::class)->conhecer(app(Schedule::class));
        $this->assertSame('Aguardando o primeiro horário', $this->situacao('frota:alertar-preventivas')['texto']);

        // No dia seguinte: dentro da tolerância e depois dela.
        Carbon::setTestNow('2026-12-27 11:10:00');
        $this->assertSame('Aguardando o primeiro horário', $this->situacao('frota:alertar-preventivas')['texto']);
        Carbon::setTestNow('2026-12-27 11:16:00');
        $this->assertSame('Atrasada', $this->situacao('frota:alertar-preventivas')['texto']);

        DB::table('sistema_tarefas')->where('comando', 'frota:alertar-preventivas')
            ->update(['ultimo_inicio' => '2026-12-27 11:00:02', 'ultimo_sucesso' => '2026-12-27 11:00:09']);
        $this->assertSame('Em dia', $this->situacao('frota:alertar-preventivas')['texto']);
    }

    public function test_agendador_parado_e_critico(): void
    {
        $this->assertSame('critico', $this->item('agendador')['situacao']);
        $this->agendadorEmDia();
        $this->assertSame('ok', $this->item('agendador')['situacao']);

        Carbon::setTestNow(now()->addMinutes(16));
        $item = $this->item('agendador');
        $this->assertSame('critico', $item['situacao']);
        $this->assertStringContainsString('26/12/2026 12:00', $item['resumo']);
    }

    public function test_banco_acusa_migracao_pendente(): void
    {
        $this->assertSame('ok', $this->item('banco')['situacao']);
        DB::table('migrations')->where('migration', '2026_12_27_100000_create_sistema_tarefas')->delete();
        $item = $this->item('banco');
        $this->assertSame('critico', $item['situacao']);
        $this->assertSame(['2026_12_27_100000_create_sistema_tarefas'], $item['detalhes']);
    }

    public function test_disco_e_fila(): void
    {
        $this->assertSame('ok', $this->item('disco')['situacao']);
        config(['saude.disco_atencao_mb' => PHP_INT_MAX]);
        $this->assertSame('atencao', $this->item('disco')['situacao']);
        config(['saude.disco_critico_mb' => PHP_INT_MAX]);
        $this->assertSame('critico', $this->item('disco')['situacao']);

        config(['queue.default' => 'database']);
        $this->assertSame('ok', $this->item('fila')['situacao']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->timestamp]);
        $this->assertSame('atencao', $this->item('fila')['situacao']);
    }

    public function test_pasta_que_falta_e_critica(): void
    {
        $this->assertSame('ok', $this->item('gravacao')['situacao']);
        File::deleteDirectory("{$this->pasta}/app/public");
        $item = $this->item('gravacao');
        $this->assertSame('critico', $item['situacao']);
        $this->assertSame(['Sem gravação em storage/app/public.'], $item['detalhes']);
    }

    public function test_romaneio_parado_ou_esgotado_e_critico(): void
    {
        $this->assertSame('ok', $this->item('romaneios')['situacao']);
        // Ids fictícios: só a situação da entrega importa aqui.
        DB::statement(DB::getDriverName() === 'sqlite' ? 'PRAGMA defer_foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS=0');
        $base = ['company_id' => 1, 'romaneio_id' => 1, 'created_at' => now()->subMinutes(5)];
        DB::table('romaneio_outbox')->insert($base + ['version_id' => 1, 'status' => 'pending']);
        $this->assertSame('ok', $this->item('romaneios')['situacao']);
        DB::table('romaneio_outbox')->insert($base + ['version_id' => 2, 'status' => 'failed']);
        $this->assertSame('critico', $this->item('romaneios')['situacao']);
        DB::table('romaneio_outbox')->delete();
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    public function test_backup_junta_pendencias_e_ultimo_erro(): void
    {
        config(['backup.ativo' => false]);
        $this->assertSame('desligado', $this->item('backup')['situacao']);

        config(['backup.ativo' => true, 'backup.pasta' => sys_get_temp_dir().'/saude-sem-copia-'.uniqid(), 'backup.externo.disco' => null]);
        $this->mock(ServicoBackup::class, function ($m) {
            $m->shouldReceive('pendencias')->with(false)->andReturn(['Não há nenhuma cópia do servidor.']);
            $m->shouldReceive('estado')->andReturn(['execucao' => ['ok' => false, 'erro' => 'sem espaço']]);
        });
        $item = $this->item('backup');
        $this->assertSame('critico', $item['situacao']);
        $this->assertContains('A última execução falhou: sem espaço', $item['detalhes']);
    }

    public function test_configuracao_insegura_so_vale_em_producao(): void
    {
        $this->assertSame('desligado', $this->item('configuracao')['situacao']);
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'app.url' => 'http://exemplo.test', 'session.secure' => false]);
        $item = $this->item('configuracao');
        $this->app['env'] = 'testing';
        $this->assertSame('critico', $item['situacao']);
        $this->assertGreaterThanOrEqual(3, count($item['detalhes']));
    }

    public function test_uma_verificacao_quebrada_nao_derruba_as_outras(): void
    {
        Schema::drop('romaneio_outbox');
        $item = $this->item('romaneios');
        $this->assertSame('critico', $item['situacao']);
        $this->assertStringNotContainsString('select', implode(' ', $item['detalhes']));
        $this->assertSame('ok', $this->item('banco')['situacao']);
    }

    public function test_avisa_so_problema_que_persiste_e_depois_que_resolveu(): void
    {
        $this->agendadorEmDia();
        $vigia = app(VigiaSaude::class);
        config(['saude.disco_critico_mb' => PHP_INT_MAX]);

        $vigia->vigiar();
        $this->assertCount(0, $this->emails());

        $this->passar(10);
        $vigia->vigiar();
        $this->assertCount(1, $this->emails());
        $this->assertStringContainsString('Espaço em disco', $this->emails()[0]);

        $this->passar(10);
        $vigia->vigiar();
        $this->assertCount(1, $this->emails());

        $this->passar(60 * 24);
        $vigia->vigiar();
        $this->assertCount(2, $this->emails());

        config(['saude.disco_critico_mb' => 0]);
        $vigia->vigiar();
        $this->assertCount(3, $this->emails());
        $this->assertStringContainsString('Problema resolvido', $this->emails()[2]);
        $vigia->vigiar();
        $this->assertCount(3, $this->emails());
    }

    public function test_comando_termina_bem_mesmo_com_problema(): void
    {
        $this->artisan('saude:vigiar --sem-aviso')->assertSuccessful();
        $this->assertSame(count(app(Schedule::class)->events()), DB::table('sistema_tarefas')->count());
        $this->assertCount(0, $this->emails());
    }

    public function test_monitor_externo_exige_segredo_e_nao_mostra_dados(): void
    {
        $segredo = str_repeat('a', 40);
        $this->get("/saude/{$segredo}")->assertNotFound();
        config(['saude.token' => 'curto']);
        $this->get('/saude/curto')->assertNotFound();
        config(['saude.token' => $segredo]);
        $this->get('/saude/'.str_repeat('b', 40))->assertNotFound();

        $resposta = $this->get("/saude/{$segredo}")->assertStatus(503)->assertJsonPath('situacao', 'critico');
        $this->assertSame(['situacao', 'criticos'], array_keys($resposta->json()));
        $this->assertContains('agendador', $resposta->json('criticos'));
        $this->assertSame([], $resposta->headers->getCookies());

        $this->agendadorEmDia();
        $this->get("/saude/{$segredo}")->assertJsonPath('criticos', [])->assertOk();
    }

    private function agendadorEmDia(): void
    {
        app(RegistroTarefas::class)->conhecer(app(Schedule::class));
        DB::table('sistema_tarefas')->update(['ultimo_inicio' => now(), 'ultimo_sucesso' => now()]);
    }

    /** Avança o relógio com o agendador funcionando. */
    private function passar(int $minutos): void
    {
        Carbon::setTestNow(now()->addMinutes($minutos));
        $this->agendadorEmDia();
    }

    private function tarefa(string $comando): Tarefa
    {
        return collect(app(Schedule::class)->events())->firstOrFail(fn ($t) => RegistroTarefas::nome($t) === $comando);
    }

    private function registro(string $comando): object
    {
        return DB::table('sistema_tarefas')->where('comando', $comando)->first();
    }

    private function situacao(string $comando): array
    {
        return collect(app(PainelSaude::class)->tarefas())->firstWhere('comando', $comando);
    }

    private function item(string $id): array
    {
        return collect(app(PainelSaude::class)->verificar())->firstWhere('id', $id);
    }

    /** @return list<string> */
    private function emails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($m) => $m->getOriginalMessage()->getSubject()."\n".$m->getOriginalMessage()->getTextBody())->values()->all();
    }
}
