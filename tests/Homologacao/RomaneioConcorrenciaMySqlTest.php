<?php

namespace Tests\Homologacao;

use App\Helpers\CompanyContext;
use App\Models\{Company, Funcionario, Module, User};
use App\Models\Frota\{Veiculo, VeiculoLocacao};
use App\Services\Frota\{RomaneioWorkflow, RomaneioOutbox};
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RomaneioConcorrenciaMySqlTest extends TestCase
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
        $barrier = storage_path('romaneio-race-'.Str::uuid());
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

    public function test_approval_receipt_and_cancellation_are_serialized(): void
    {
        $company = Company::create(['name' => 'Empresa QA fictícia', 'slug' => 'romaneio-qa', 'is_active' => true]);
        $users = [];
        foreach (['admin', 'manager', 'manager', 'motorista'] as $type) {
            $user = User::factory()->create(['type' => $type]);
            $user->companies()->attach($company, ['role' => $type]); $users[] = $user;
        }
        [$creator, $approver, $secondApprover, $driver] = $users;
        CompanyContext::set($company); $this->actingAs($creator);
        foreach ([[$creator, 'romaneios'], [$approver, 'romaneios-aprovacoes'], [$secondApprover, 'romaneios-aprovacoes'], [$driver, 'romaneios-recebimentos']] as [$user, $slug]) {
            $module = Module::firstOrCreate(['slug' => 'frota.'.$slug], ['name' => $slug, 'route_name' => $slug === 'romaneios-recebimentos' ? 'mobile.romaneios.index' : 'admin.frota.'.$slug.'.index', 'is_active' => true]);
            $user->modulePermissions()->create(['company_id' => $company->id, 'module_id' => $module->id,
                'can_list' => true, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true]);
        }
        $employee = Funcionario::create(['company_id' => $company->id, 'nome' => 'Funcionário QA fictício']);
        $driver->funcionario()->attach($employee, ['company_id' => $company->id]);
        $vehicle = Veiculo::create(['company_id' => $company->id, 'prefixo' => 'QA-01', 'placa' => 'QAQ1A11', 'situacao' => 'Ativo', 'tipo_km' => true]);
        $address = ['logradouro' => 'Rua Fictícia', 'numero' => '1', 'cidade' => 'Cidade Exemplo', 'uf' => 'SP'];
        $movement = VeiculoLocacao::create(['company_id' => $company->id, 'veiculo_id' => $vehicle->id, 'id_funcionario_destino' => $employee->id, 'data_inicio' => '2026-11-29', 'origem_endereco' => $address, 'destino_endereco' => $address]);
        $flow = app(RomaneioWorkflow::class);
        $root = $flow->create(['movimentacao_id' => $movement->id, 'motorista_user_id' => $driver->id, 'destinatario' => 'Destinatário QA', 'itens' => [['descricao' => 'Caixa QA', 'quantidade' => '1', 'unidade' => 'CX', 'volumes' => 1, 'peso_kg' => '2']]], $creator);
        $root = $flow->action($root, 'submeter', ['lock_version' => $root->lock_version], $creator);
        $version = $root->versoes()->firstOrFail();
        $url = route('admin.frota.romaneios-aprovacoes.action', [$root, 'aprovar']);
        $payload = ['lock_version' => $root->lock_version, 'version_id' => $version->id, 'version_hash' => $version->hash];
        $this->assertSame([302, 409], $this->race($company, [[$approver, $url, $payload], [$secondApprover, $url, $payload]]));
        $this->assertDatabaseCount('romaneio_aprovacoes', 1); $this->assertDatabaseCount('romaneio_outbox', 1);
        $this->assertSame(1, app(RomaneioOutbox::class)->process()['delivered']);
        $url = route('mobile.api.romaneios.receive', $version);
        $payload = ['client_uuid' => (string)Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true];
        $this->assertSame([200, 200], $this->race($company, [[$driver, $url, $payload], [$driver, $url, $payload]]));
        $this->assertDatabaseCount('romaneio_recebimentos', 1);
        $root->refresh();
        $this->assertSame([200, 302], $this->race($company, [[$creator, route('admin.frota.romaneios.cancel', $root), ['lock_version' => $root->lock_version, 'motivo' => 'Cancelamento QA']], [$driver, $url, $payload]]));
        $this->assertSame('cancelado', $root->fresh()->status);
        $this->assertDatabaseCount('romaneio_recebimentos', 1);
        $this->actingAs($driver)->postJson(route('mobile.api.romaneios.action', [$version, 'iniciar']), ['client_uuid' => (string)Str::uuid()])->assertStatus(409);
    }
}
