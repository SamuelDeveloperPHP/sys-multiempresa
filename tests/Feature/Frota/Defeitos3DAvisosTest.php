<?php

namespace Tests\Feature\Frota;

use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoEnvio;
use App\Models\Frota\DefeitoPolitica;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\User;
use App\Services\Frota\Defeitos\AvisosPrazo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Isolamento\IsolamentoTestCase;

/** E-mails de defeito crítico e de prazo, e a configuração deles. */
class Defeitos3DAvisosTest extends IsolamentoTestCase
{
    private const URL = '/admin/frota/defeitos-3d';

    private Company $empresa;
    private Company $outra;
    private User $gestor;
    private User $mecanico;
    private Veiculo $veiculo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 13:00:00'); // 10h em São Paulo, quinta-feira
        [$this->empresa, $this->gestor, $this->outra] = $this->duasEmpresas();
        $this->liberar($this->gestor, $this->empresa);
        $this->mecanico = $this->criarUsuario($this->empresa, 'user');
        $this->liberar($this->mecanico, $this->empresa);
        $this->veiculo = $this->criarVeiculo($this->empresa);
        $this->politica($this->empresa, ['patio@a.test']);
        $this->politica($this->outra, ['patio@b.test']);
    }

    public function test_cada_aviso_sai_uma_vez_e_volta_a_valer_quando_o_prazo_muda(): void
    {
        $critico = $this->novo('critica');
        $media = $this->novo('media');
        $this->assertSame([[['patio@a.test'], [$critico]]], $this->rodar());
        $this->assertStringContainsString("{$this->veiculo->prefixo} não pode rodar", $this->assuntos()[0]);
        $this->assertSame([], $this->rodar());

        $this->travel(25)->hours(); // o crítico venceu
        $this->assertSame([[['patio@a.test'], [$critico]]], $this->rodar());
        $this->mudar($critico, ['status' => 'resolvido', 'texto' => 'Feito']);

        $this->travel(5 * 24)->hours(); // faltam 23 h para o médio
        $this->assertSame([[['patio@a.test'], [$media]]], $this->rodar());
        $this->assertSame([], $this->rodar());
        $this->mudar($media, ['prazo_em' => now()->addDays(5)->toIso8601String(), 'texto' => 'Peça em falta']);
        $this->assertSame([], $this->rodar());
        $this->travel(4 * 24 + 1)->hours();
        $this->assertSame([[['patio@a.test'], [$media]]], $this->rodar());
        $this->travel(24)->hours();
        $this->assertSame([[['patio@a.test'], [$media]]], $this->rodar());
        $this->assertSame([], $this->rodar());
    }

    public function test_de_noite_so_o_critico_avisa(): void
    {
        $alta = $this->novo('alta');
        $this->travelTo('2026-12-14 02:00:00'); // 23h do dia 13; o prazo da alta venceu
        $critico = $this->novo('critica');
        $this->assertSame([[['patio@a.test'], [$critico]]], $this->rodar());
        $this->travelTo('2026-12-14 10:05:00'); // 7h05
        $this->assertSame([[['patio@a.test'], [$alta]]], $this->rodar());
    }

    public function test_responsavel_recebe_so_os_dele_e_nao_recebe_em_dobro(): void
    {
        [$a, $b] = [$this->novo('alta'), $this->novo('alta')];
        $this->mudar($a, ['responsavel_id' => $this->mecanico->id]);
        $this->mudar($b, ['responsavel_id' => $this->gestor->id]); // assumiu sozinho: já sabe
        $this->assertSame([[[$this->mecanico->email], [$a]]], $this->rodar());
        $this->assertSame([], $this->rodar());

        $this->travel(49)->hours();
        $this->assertEqualsCanonicalizing([[['patio@a.test'], [$a, $b]], [[$this->mecanico->email], [$a]], [[$this->gestor->email], [$b]]], $this->rodar());

        // Quem está na lista da empresa recebe um e-mail só.
        $this->politica($this->empresa, ['patio@a.test', mb_strtoupper($this->mecanico->email)]);
        $this->travel(24)->hours();
        $this->assertCount(2, $this->rodar());

        // Voltou a ser responsável: avisa de novo. Perdeu a permissão: não recebe.
        $this->mudar($a, ['responsavel_id' => null]);
        $this->mudar($a, ['responsavel_id' => $this->mecanico->id]);
        $this->assertSame([[[$this->mecanico->email], [$a]]], $this->rodar());
        $this->mudar($a, ['responsavel_id' => null]);
        $this->mudar($a, ['responsavel_id' => $this->mecanico->id]);
        $this->mecanico->modulePermissions()->update(['can_edit' => false]);
        $this->assertSame([], $this->rodar());
    }

    public function test_falha_de_email_nao_perde_o_aviso_e_espera_para_tentar_de_novo(): void
    {
        $id = $this->novo('critica');
        $quebrado = new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void { throw new TransportException('senha errada para usuario@servidor'); }
            public function __toString(): string { return 'quebrado'; }
        };
        Mail::extend('quebrado', fn () => $quebrado);
        config(['mail.mailers.quebrado' => ['transport' => 'quebrado']]);
        $normal = config('mail.default');
        $rodar = function (bool $falha) use ($normal) {
            config(['mail.default' => $falha ? 'quebrado' : $normal]);

            return app(AvisosPrazo::class)->processar($this->empresa);
        };
        $falhou = $rodar(true)[0];
        $this->assertSame(['falhou', 'O servidor de e-mail não aceitou a mensagem (TransportException).'], [$falhou->situacao, $falhou->erro]); // sem usuário nem senha
        $this->assertSame([], app(AvisosPrazo::class)->processar($this->empresa)); // ainda na espera de 5 min
        $this->travel(6)->minutes();
        $this->assertSame(2, $rodar(true)[0]->tentativas);
        $this->travel(6)->minutes();
        $this->assertSame([], app(AvisosPrazo::class)->processar($this->empresa)); // agora espera 10
        $this->travel(6)->minutes();
        $envio = $rodar(false)[0];
        $this->assertSame(['enviado', 3, [$id], null], [$envio->situacao, $envio->tentativas, $envio->defeitos, $envio->erro]);
        $this->assertSame([1, 1], [DefeitoEnvio::withoutGlobalScopes()->count(), DB::table('frota_defeito_avisos')->count()]);
    }

    public function test_empresas_nao_se_misturam_e_uma_com_erro_nao_cala_a_outra(): void
    {
        $daOutra = $this->criarVeiculo($this->outra);
        $meu = $this->novo('critica');
        $dela = $this->criarRegistro(Defeito::class, $this->outra, ['veiculo_id' => $daOutra->id, 'status' => 'aberto', 'gravidade' => 'critica', 'tipo' => 'Trinca', 'prazo_em' => now()->addDay(), 'parte_nome' => null]);
        $removido = $this->criarVeiculo($this->empresa);
        $this->criarRegistro(Defeito::class, $this->empresa, ['veiculo_id' => $removido->id, 'status' => 'aberto', 'gravidade' => 'critica', 'prazo_em' => now()->addDay()]);
        DB::table('veiculos')->where('id', $removido->id)->update(['deleted_at' => now()]);

        $this->artisan('frota:alertar-defeitos --dry-run')->expectsOutputToContain('nada foi gravado nem enviado')->assertSuccessful();
        $this->assertSame(0, DefeitoEnvio::withoutGlobalScopes()->count());
        $this->artisan('frota:alertar-defeitos')->assertSuccessful();
        $this->assertSame([[['patio@a.test'], [$meu]], [['patio@b.test'], [$dela->id]]],
            DefeitoEnvio::withoutGlobalScopes()->orderBy('company_id')->get()->map(fn ($e) => [$e->destinatarios, $e->defeitos])->all());
        $this->assertStringNotContainsString($daOutra->prefixo, $this->corpos()[0]);

        DB::table('frota_defeito_politicas')->update(['emails' => null]);
        DB::table('companies')->update(['email' => null]);
        DB::table('users')->update(['type' => 'user']);
        config(['frota.alertas_email' => []]);
        $this->artisan("frota:alertar-defeitos --teste --empresa={$this->empresa->id}")->expectsOutputToContain('Nenhum destinatário')->assertFailed();
    }

    public function test_resumo_repete_so_o_que_segue_atrasado_e_avisos_podem_ser_desligados(): void
    {
        $this->artisan('frota:alertar-defeitos --resumo')->assertSuccessful();
        $atrasado = $this->novo('critica');
        $this->novo('baixa');
        $this->travel(30)->hours();
        $this->artisan('frota:alertar-defeitos --resumo')->assertSuccessful();
        $this->artisan('frota:alertar-defeitos --resumo')->assertSuccessful();
        $this->assertSame([[$atrasado], [$atrasado]], DefeitoEnvio::withoutGlobalScopes()->get()->pluck('defeitos')->all());
        DefeitoPolitica::withoutGlobalScopes()->update(['avisar' => false]);
        $this->assertSame([], $this->rodar());
        $this->artisan('frota:alertar-defeitos --resumo')->assertSuccessful();
        $this->assertSame(2, DefeitoEnvio::withoutGlobalScopes()->count());
    }

    public function test_configuracao_so_para_quem_trata_e_sino_mostra_os_meus_atrasados(): void
    {
        $prazos = ['horas_critica' => 24, 'horas_alta' => 72, 'horas_media' => 168, 'horas_baixa' => 720];
        $this->entrar()->put(self::URL.'/prazos', $prazos + ['emails' => ['errado']])->assertSessionHasErrors('emails.0');
        $this->entrar()->put(self::URL.'/prazos', $prazos + ['avisar' => true, 'emails' => ['um@a.test', 'um@a.test']])->assertSessionHas('success');
        $this->assertSame(['avisar' => true, 'emails' => ['um@a.test']], DefeitoPolitica::avisosDaEmpresa($this->empresa->id));
        $this->entrar()->post(self::URL.'/avisos/testar')->assertSessionHas('success', 'E-mail de teste enviado para um@a.test.');
        $this->entrar()->get(self::URL)->assertInertia(fn ($p) => $p->where('avisos.emails', ['um@a.test'])->where('avisos.envios.0.motivo', 'teste')->etc());

        $leitor = $this->criarUsuario($this->empresa, 'user');
        $this->liberar($leitor, $this->empresa, ['list', 'view']);
        $this->comContexto($leitor, $this->empresa)->get(self::URL)->assertInertia(fn ($p) => $p->where('avisos', null)->etc());
        $this->comContexto($leitor, $this->empresa)->post(self::URL.'/avisos/testar')->assertForbidden();

        $id = $this->novo('critica');
        $this->mudar($id, ['responsavel_id' => $this->mecanico->id]);
        $sino = fn ($quem) => $this->comContexto($quem, $this->empresa)->getJson('/avisos')->json('defeitos3d.meus_vencidos');
        $this->assertSame(0, $sino($this->mecanico));
        $this->travel(25)->hours();
        $this->assertSame([1, 0], [$sino($this->mecanico), $sino($this->gestor)]);
    }

    // ---------------------------------------------------------------------

    /** @return list<array{0: list<string>, 1: list<int>}> destinatários e defeitos de cada e-mail que saiu agora */
    private function rodar(): array
    {
        return array_map(fn (DefeitoEnvio $e) => [$e->destinatarios, $e->defeitos], app(AvisosPrazo::class)->processar($this->empresa));
    }

    private function mensagens()
    {
        return collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage());
    }

    private function assuntos(): array
    {
        return $this->mensagens()->map->getSubject()->all();
    }

    private function corpos(): array
    {
        return $this->mensagens()->map->getTextBody()->all();
    }

    private function politica(Company $empresa, array $emails): void
    {
        DefeitoPolitica::withoutGlobalScopes()->updateOrCreate(['company_id' => $empresa->id], ['horas_critica' => 24, 'horas_alta' => 72, 'horas_media' => 168, 'horas_baixa' => 720, 'emails' => $emails]);
    }

    private function entrar()
    {
        return $this->comContexto($this->gestor, $this->empresa);
    }

    private function novo(string $gravidade): int
    {
        return $this->entrar()->postJson(self::URL, ['veiculo_id' => $this->veiculo->id, 'tipo' => 'Vazamento', 'descricao' => 'Óleo', 'gravidade' => $gravidade])->assertCreated()->json('defeito.id');
    }

    private function mudar(int $id, array $dados): void
    {
        $this->entrar()->patchJson(self::URL."/{$id}", $dados)->assertOk();
    }

    private function liberar(User $usuario, Company $empresa, array $habilidades = self::TODAS_AS_HABILIDADES): void
    {
        $modulo = Module::firstOrCreate(['slug' => 'frota.defeitos-3d'], ['name' => 'Defeitos 3D', 'route_name' => 'admin.frota.defeitos-3d.index', 'is_active' => true]);
        $usuario->modulePermissions()->create(['company_id' => $empresa->id, 'module_id' => $modulo->id] + collect($habilidades)->mapWithKeys(fn ($h) => ["can_$h" => true])->all());
    }
}
