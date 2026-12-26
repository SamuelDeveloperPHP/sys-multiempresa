<?php

namespace Tests\Homologacao;

use App\Helpers\CompanyContext;
use App\Models\{Company, Module, User};
use App\Models\Frota\{Pneu, PneuAlerta, PneuAlertaEnvio, PneuRegraMedida, Veiculo};
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\{AvaliadorPneus, RegrasPneus};
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PneuAlertasMySqlTest extends TestCase
{
    use DatabaseTruncation;

    protected function beforeTruncatingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'frota_qa') {
            $this->markTestSkipped('Exige a instância MySQL descartável do executor.');
        }
    }

    private function race(Company $company, array $requests): array
    {
        $barrier = storage_path('pneu-race-'.Str::uuid());
        $processes = [];
        try {
            foreach ($requests as $i => [$actor, $url, $payload]) {
                $input = $barrier.'.'.$i.'.json';
                file_put_contents($input, json_encode([$company->id, $actor->id, $url, $payload, $barrier], JSON_THROW_ON_ERROR));
                $process = new Process([PHP_BINARY, __DIR__.'/support/requisicao.php', $input], base_path(), timeout: 120);
                $process->start(); $processes[] = $process;
            }
            $deadline = microtime(true) + 90;
            foreach ($processes as $i => $process) {
                while (!is_file($barrier.'.'.$i.'.json.ready')) {
                    if (!$process->isRunning() || microtime(true) >= $deadline) $this->fail('Barreira não alcançada: '.$process->getErrorOutput());
                    usleep(10000); clearstatcache();
                }
            }
            touch($barrier); $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertMatchesRegularExpression('/HTTP (200|302|409)/', $process->getOutput(), $process->getErrorOutput());
                preg_match('/HTTP (\d+)/', $process->getOutput(), $match); $statuses[] = (int)$match[1];
            }
            sort($statuses); return $statuses;
        } finally {
            foreach ($processes as $i => $process) {
                $process->stop();
                foreach (['.json', '.json.ready'] as $suffix) if (is_file($barrier.'.'.$i.$suffix)) unlink($barrier.'.'.$i.$suffix);
            }
            if (is_file($barrier)) unlink($barrier);
        }
    }

    public function test_avaliacoes_e_reenvios_simultaneos_nao_duplicam(): void
    {
        $company = Company::create(['name' => 'Empresa QA fictícia', 'slug' => 'pneus-qa', 'is_active' => true, 'email' => 'qa@example.test']);
        $user = User::factory()->create(['type' => 'admin']);
        $user->companies()->attach($company, ['role' => 'admin']);
        $module = Module::firstOrCreate(['slug' => 'frota.pneus'], ['name' => 'Pneus', 'route_name' => 'admin.frota.pneus.index', 'is_active' => true]);
        $user->modulePermissions()->create(['company_id' => $company->id, 'module_id' => $module->id, 'can_list' => true, 'can_edit' => true]);
        CompanyContext::set($company);
        $vehicle = Veiculo::create(['company_id' => $company->id, 'prefixo' => 'QA-01', 'placa' => 'QAQ1A11', 'situacao' => 'Ativo', 'tipo_km' => true, 'config_pneus' => 'passeio_4x2']);
        PneuRegraMedida::create(['company_id' => $company->id, 'medida' => '225/75 R16', 'medida_chave' => RegrasPneus::chave('225/75 R16'), 'estoque_minimo' => 5, 'pressao_min' => 60]);
        foreach (['1E', '1D', '2E', '2D'] as $posicao) {
            $pneu = Pneu::create(['company_id' => $company->id, 'numero_fogo' => "QA-{$posicao}", 'medida' => '225/75R16', 'dot' => '2010', 'situacao' => 'estoque', 'vida_atual' => 0]);
            app(PneuOperationService::class)->montar($vehicle, $pneu->id, $posicao, now()->toDateString(), 1000, null);
            app(PneuOperationService::class)->inspecionar($pneu, ['data' => now()->toDateString(), 'sulco_mm' => 1.55, 'pressao_psi' => 59.5], null);
        }
        $esperados = PneuAlerta::whereNull('resolvido_em')->count();
        $this->assertSame(13, $esperados); // sulco, pressão e idade de quatro pneus, mais o estoque mínimo
        $this->assertSame(4, PneuAlerta::where('tipo', 'sem_inspecao')->whereNotNull('resolvido_em')->count());
        $this->assertSame(['abertos' => 0, 'resolvidos' => 0], app(AvaliadorPneus::class)->avaliar($company->id));

        PneuAlerta::query()->delete();
        $url = route('admin.frota.pneus.alertas.avaliar');
        $this->assertSame([302, 302, 302], $this->race($company, array_fill(0, 3, [$user, $url, []])));
        $this->assertSame($esperados, PneuAlerta::whereNull('resolvido_em')->count());
        $this->assertSame($esperados, PneuAlerta::count());

        $envio = PneuAlertaEnvio::create(['company_id' => $company->id, 'motivo' => 'novos', 'situacao' => 'falhou', 'tentativas' => 1,
            'destinatarios' => ['qa@example.test'], 'alertas' => PneuAlerta::pluck('id')->all()]);
        $url = route('admin.frota.pneus.alertas.reenviar', $envio->id);
        $this->assertSame([302, 302], $this->race($company, [[$user, $url, []], [$user, $url, []]]));
        $this->assertSame(['enviado', 2], [$envio->refresh()->situacao, $envio->tentativas]);
    }
}
