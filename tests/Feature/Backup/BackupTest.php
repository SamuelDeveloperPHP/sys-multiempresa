<?php

namespace Tests\Feature\Backup;

use App\Services\Backup\AvisoBackup;
use App\Services\Backup\BackupException;
use App\Services\Backup\BancoBackup;
use App\Services\Backup\CifraBackup;
use App\Services\Backup\RepositorioBackup;
use App\Services\Backup\ServicoBackup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** O banco real é testado em tests/Homologacao/BackupMySqlTest.php; aqui ele é simulado. */
class BackupTest extends TestCase
{
    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raiz = sys_get_temp_dir().'/backup-teste-'.Str::random(10);
        File::makeDirectory("{$this->raiz}/origem/sub", 0755, true);
        File::put("{$this->raiz}/origem/a.txt", 'conteúdo confidencial');
        File::put("{$this->raiz}/origem/sub/copia de a.txt", 'conteúdo confidencial');
        File::put("{$this->raiz}/origem/vazio.bin", '');
        File::put("{$this->raiz}/origem/grande.bin", random_bytes(200000));
        config([
            'backup.pasta'            => "{$this->raiz}/backup",
            'backup.chave'            => base64_encode(random_bytes(32)),
            'backup.arquivos'         => ['storage/app/private' => "{$this->raiz}/origem"],
            'backup.ignorar'          => ['storage/app/private/ignorada'],
            'backup.externo.disco'    => null,
            'backup.banco_ensaio'     => null,
            'backup.espaco_minimo_mb' => 1,
            'backup.avisos_email'     => ['ti@example.test'],
        ]);
        $this->simularBanco();
        Carbon::setTestNow('2026-12-26 02:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->raiz);
        parent::tearDown();
    }

    public function test_copia_cifrada_sem_repetir_conteudo_e_restaura_igual(): void
    {
        File::makeDirectory("{$this->raiz}/origem/ignorada");
        File::put("{$this->raiz}/origem/ignorada/x.txt", 'x');

        $this->artisan('backup:executar')->assertSuccessful();

        $resumo = $this->unicaCopia();
        $this->assertSame(4, $resumo['arquivos']);
        $this->assertCount(3, RepositorioBackup::local()->objetos()); // os dois iguais viram um
        foreach (File::allFiles("{$this->raiz}/backup") as $arquivo) {
            $this->assertStringNotContainsString('confidencial', $arquivo->getContents());
            $this->assertStringNotContainsString('segredo do banco', (string) @gzdecode($arquivo->getContents()));
        }
        $this->assertDirectoryDoesNotExist("{$this->raiz}/backup/temp");

        $this->artisan('backup:verificar')->assertSuccessful();
        $this->artisan('backup:restaurar', ['--pasta' => "{$this->raiz}/volta"])->assertSuccessful();
        foreach (['a.txt', 'sub/copia de a.txt', 'vazio.bin', 'grande.bin'] as $nome) {
            $this->assertFileEquals("{$this->raiz}/origem/{$nome}", "{$this->raiz}/volta/storage/app/private/{$nome}");
        }
    }

    public function test_segunda_copia_so_guarda_o_que_mudou(): void
    {
        $servico = app(ServicoBackup::class);
        $servico->executar();
        $antes = RepositorioBackup::local()->objetos();

        Carbon::setTestNow('2026-12-27 02:30:00');
        File::put("{$this->raiz}/origem/novo.txt", 'novo');
        File::put("{$this->raiz}/origem/a.txt", 'mudou de verdade');
        $servico->executar();

        $this->assertCount(2, RepositorioBackup::local()->copias());
        $this->assertCount(2, array_diff_key(RepositorioBackup::local()->objetos(), $antes));
        // A cópia antiga continua inteira, com o conteúdo antigo.
        $servico->restaurar('2026-12-26_023000', null, "{$this->raiz}/ontem");
        $this->assertSame('conteúdo confidencial', File::get("{$this->raiz}/ontem/storage/app/private/a.txt"));
    }

    public function test_limpeza_apaga_copias_vencidas_e_so_o_conteudo_sem_uso(): void
    {
        config(['backup.manter' => ['dias' => 1, 'semanas' => 0, 'meses' => 0]]);
        $servico = app(ServicoBackup::class);
        $servico->executar();
        File::put("{$this->raiz}/origem/grande.bin", 'agora pequeno');
        Carbon::setTestNow('2026-12-29 02:30:00');
        $servico->executar();

        $this->assertSame('2026-12-29_023000', $this->unicaCopia()['id']);
        $this->assertCount(3, RepositorioBackup::local()->objetos());
        $this->assertSame('2026-12-29_023000', $servico->verificar()['id']);
    }

    public function test_trocar_a_chave_nao_apaga_o_conteudo_das_copias_antigas(): void
    {
        $antiga = config('backup.chave');
        $servico = app(ServicoBackup::class);
        $servico->executar();
        config(['backup.chave' => base64_encode(random_bytes(32))]);
        Carbon::setTestNow('2026-12-27 02:30:00');
        $servico->executar();
        $servico->verificar();

        $this->artisan('backup:verificar', ['copia' => '2026-12-26_023000', '--sem-aviso' => true])
            ->expectsOutputToContain('outra BACKUP_CHAVE')->assertFailed();
        config(['backup.chave' => $antiga]);
        $this->assertSame(3, $servico->verificar('2026-12-26_023000')['objetos']);
    }

    public function test_conferencia_descobre_arquivo_alterado_cortado_ou_ausente(): void
    {
        Mail::fake();
        app(ServicoBackup::class)->executar();
        $objetos = collect(File::allFiles("{$this->raiz}/backup/objetos"))->sortByDesc(fn ($f) => $f->getSize());
        $alvo = $objetos->first()->getPathname();
        $original = File::get($alvo);

        $alterado = $original;
        $alterado[1000] = chr(ord($alterado[1000]) ^ 1);
        foreach ([$alterado, substr($original, 0, 65600), substr($original, 0, 29 + 65536 + 17)] as $ruim) {
            File::put($alvo, $ruim);
            $this->artisan('backup:verificar', ['--sem-aviso' => true])->assertFailed();
        }
        File::delete($alvo);
        $this->artisan('backup:verificar', ['--sem-aviso' => true])->expectsOutputToContain('Falta na cópia')->assertFailed();
        $this->assertFalse(app(ServicoBackup::class)->estado()['verificacao']['ok']);

        // A cópia seguinte percebe a falta e guarda o conteúdo de novo.
        Carbon::setTestNow('2026-12-27 02:30:00');
        app(ServicoBackup::class)->executar();
        $this->artisan('backup:verificar')->assertSuccessful();
    }

    public function test_copia_externa_vai_cifrada_e_nao_depende_da_pasta_local(): void
    {
        $this->ligarExterno();
        $servico = app(ServicoBackup::class);
        $this->assertSame('ok', $servico->executar()['externo']);

        // Servidor perdido: só a cópia externa sobrou, e uma nova execução não a apaga.
        File::deleteDirectory("{$this->raiz}/backup");
        $servico->restaurar(null, null, "{$this->raiz}/volta", true);
        $this->assertSame('conteúdo confidencial', File::get("{$this->raiz}/volta/storage/app/private/a.txt"));
        File::cleanDirectory("{$this->raiz}/origem");
        Carbon::setTestNow('2026-12-27 02:30:00');
        $servico->executar();
        $this->assertCount(2, RepositorioBackup::externo()->copias());
        $this->assertSame(3, $servico->verificar('2026-12-26_023000', true)['objetos']);
    }

    public function test_copia_externa_sem_chave_e_recusada(): void
    {
        $this->ligarExterno();
        config(['backup.chave' => null]);

        $this->expectException(BackupException::class);
        app(ServicoBackup::class)->executar();
    }

    public function test_falha_da_copia_externa_avisa_e_mantem_a_local(): void
    {
        $this->ligarExterno();
        File::put("{$this->raiz}/fora", 'um arquivo no lugar da pasta');
        $avisos = $this->capturarAvisos();

        $this->artisan('backup:executar')->assertFailed();

        $this->unicaCopia();
        $this->assertStringContainsString('externa falhou', $avisos[0]['linhas'][0]);
    }

    public function test_falha_avisa_sem_vazar_detalhe_e_nao_deixa_copia_pela_metade(): void
    {
        $this->mock(BancoBackup::class)->shouldReceive('copiar')->andThrow(new \RuntimeException('SQLSTATE senha=interna'));
        $avisos = $this->capturarAvisos();

        $this->artisan('backup:executar')->doesntExpectOutputToContain('senha=interna')->assertFailed();

        $this->assertSame([], RepositorioBackup::local()->copias());
        $this->assertCount(1, $avisos);
        $this->assertStringNotContainsString('senha=interna', json_encode($avisos));
        $this->assertStringNotContainsString('senha=interna', File::get("{$this->raiz}/backup/estado.json"));
    }

    public function test_vigia_avisa_copia_atrasada_ausente_ou_nunca_conferida(): void
    {
        $avisos = $this->capturarAvisos();
        $this->artisan('backup:vigiar')->expectsOutputToContain('Não há nenhuma cópia')->assertFailed();

        app(ServicoBackup::class)->executar();
        $this->artisan('backup:vigiar')->expectsOutputToContain('Nenhuma cópia foi conferida')->assertFailed();
        app(ServicoBackup::class)->verificar();
        $this->artisan('backup:vigiar')->assertSuccessful();
        $this->assertCount(2, $avisos);

        Carbon::setTestNow('2026-12-27 09:00:00'); // 30h30 depois
        $this->artisan('backup:vigiar')->expectsOutputToContain('25/12/2026 23:30')->assertFailed();
        $this->assertCount(3, $avisos);
    }

    public function test_aviso_vai_por_email_para_os_destinatarios(): void
    {
        config(['mail.default' => 'array']);
        app(AvisoBackup::class)->enviar('O backup FALHOU', ['motivo']);

        $mensagem = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame('ti@example.test', $mensagem->getTo()[0]->getAddress());
        $this->assertStringContainsString('motivo', $mensagem->getTextBody());
    }

    public function test_restauracao_so_aceita_pasta_vazia(): void
    {
        app(ServicoBackup::class)->executar();

        $this->artisan('backup:restaurar', ['--pasta' => "{$this->raiz}/origem"])
            ->expectsOutputToContain('não está vazia')->assertFailed();
        $this->assertSame('conteúdo confidencial', File::get("{$this->raiz}/origem/a.txt"));
        $this->artisan('backup:restaurar')->assertExitCode(2);
    }

    public function test_duas_execucoes_ao_mesmo_tempo_nao_se_misturam(): void
    {
        RepositorioBackup::local();
        $trava = fopen("{$this->raiz}/backup/trava", 'c');
        flock($trava, LOCK_EX);
        $this->artisan('backup:executar', ['--sem-aviso' => true])->expectsOutputToContain('em andamento')->assertFailed();
        fclose($trava);
        $this->artisan('backup:executar')->assertSuccessful();
    }

    public function test_chave_gerada_serve_e_chave_invalida_e_recusada(): void
    {
        $this->artisan('backup:gerar-chave')->expectsOutputToContain('BACKUP_CHAVE=')->assertSuccessful();
        config(['backup.chave' => 'curta']);
        $this->expectException(BackupException::class);
        CifraBackup::daConfiguracao();
    }

    private function simularBanco(): void
    {
        $this->mock(BancoBackup::class)->shouldReceive('copiar')->andReturnUsing(function (string $destino) {
            File::put($destino, gzencode("INSERT 'segredo do banco';\n-- @@FIM@@\n"));

            return ['tabelas' => ['users' => ['linhas' => 1, 'hash' => 'x']], 'avisos' => []];
        });
    }

    private function ligarExterno(): void
    {
        config(['backup.externo.disco' => 'externo_teste',
            'filesystems.disks.externo_teste' => ['driver' => 'local', 'root' => "{$this->raiz}/fora", 'throw' => true]]);
    }

    private function unicaCopia(): array
    {
        $copias = RepositorioBackup::local()->copias();
        $this->assertCount(1, $copias);

        return reset($copias);
    }

    private function capturarAvisos(): \ArrayObject
    {
        $avisos = new \ArrayObject;
        $this->mock(AvisoBackup::class)->shouldReceive('enviar')
            ->andReturnUsing(fn (string $titulo, array $linhas) => $avisos->append(compact('titulo', 'linhas')));

        return $avisos;
    }
}
