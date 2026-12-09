<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Funcionario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FuncionariosDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_reset_backs_up_old_data_and_creates_exactly_seven_employees_per_branch(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Empresa fictícia', 'slug' => 'demo']);
        $old = Funcionario::withoutGlobalScopes()->create(['company_id' => $company->id, 'nome' => 'Cadastro anterior', 'status' => 'Ativo']);
        DB::table('anexos_funcionarios')->insert(['id_funcionario' => $old->id, 'nome_arquivo' => 'Anterior']);
        $this->artisan('demo:reiniciar-funcionarios', ['--company' => $company->id])->assertSuccessful();
        $this->assertDatabaseCount('funcionarios', 1);
        $this->artisan('demo:reiniciar-funcionarios', ['--company' => $company->id, '--execute' => true])->assertSuccessful();
        $this->assertDatabaseCount('funcionarios', 21);
        $this->assertDatabaseCount('anexos_funcionarios', 0);
        $this->assertSame(range(1, 21), DB::table('funcionarios')->orderBy('id')->pluck('id')->all());
        $this->assertSame([7, 7, 7], DB::table('funcionarios')->selectRaw('id_obra, COUNT(*) as total')->groupBy('id_obra')->pluck('total')->all());
        $this->assertSame(['Filial 1', 'Filial 2', 'Filial 3'], DB::table('obras')->orderBy('id')->pluck('nome_fantasia')->all());
        foreach (DB::table('funcionarios')->get() as $employee) {
            $this->assertSame('Funcionário '.$employee->id, $employee->nome);
            $this->assertStringEndsWith('@example.invalid', $employee->email);
        }
        $backups = Storage::disk('local')->files('demo-backups');
        $this->assertCount(1, $backups);
        $backup = json_decode(gzdecode(Storage::disk('local')->get($backups[0])), true);
        $this->assertSame('Cadastro anterior', $backup['tables']['funcionarios'][0]['nome']);
        $this->artisan('demo:reiniciar-funcionarios', ['--company' => $company->id, '--execute' => true])->assertSuccessful();
        $this->assertDatabaseCount('obras', 3);
        $this->assertDatabaseCount('funcionarios', 21);
    }

    public function test_reset_refuses_a_non_local_environment(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('demo:reiniciar-funcionarios', ['--company' => 1, '--execute' => true])->assertFailed();
    }

    public function test_full_operation_reset_restarts_branch_ids_and_preserves_access_and_companies(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $this->markTestSkipped('demo:reiniciar-operacao só roda no MySQL do banco local sys_engeativos, de propósito (trava contra apagar dados reais).');
        }
        Storage::fake('local');
        \Illuminate\Support\Facades\Schema::table('funcao_funcionarios', fn($table) => $table->string('codigo'));
        $company = Company::create(['name' => 'Empresa fictícia', 'slug' => 'demo']);
        $user = \App\Models\User::factory()->create(['type' => 'super_admin']);
        $user->companies()->attach($company->id, ['role' => 'owner']);
        DB::table('obras')->insert(['id' => 45, 'company_id' => $company->id, 'nome_fantasia' => 'Anterior']);
        DB::table('veiculos')->insert(['id' => 90, 'company_id' => $company->id, 'obra_id' => 45, 'prefixo' => 'Anterior']);
        $this->artisan('demo:reiniciar-operacao', ['--company' => $company->id])->assertSuccessful();
        $this->assertDatabaseHas('obras', ['id' => 45]);
        $this->artisan('demo:reiniciar-operacao', ['--company' => $company->id, '--execute' => true])->assertSuccessful();
        $this->assertSame([1, 2, 3], DB::table('obras')->orderBy('id')->pluck('id')->all());
        $this->assertSame(range(1, 21), DB::table('funcionarios')->orderBy('id')->pluck('id')->all());
        $this->assertSame([7, 7, 7], DB::table('funcionarios')->selectRaw('id_obra, COUNT(*) as total')->groupBy('id_obra')->pluck('total')->all());
        $this->assertDatabaseCount('veiculos', 0);
        $this->assertDatabaseCount('estoque_movimentacoes', 0);
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('company_user', ['company_id' => $company->id, 'user_id' => $user->id]);
        $this->assertDatabaseCount('companies', 1);
        $backups = Storage::disk('local')->files('demo-backups');
        $this->assertCount(1, $backups);
        $lines = explode("\n", trim(gzdecode(Storage::disk('local')->get($backups[0]))));
        $oldBranches = [];
        foreach ($lines as $line) {
            $entry = json_decode($line, true);
            if (($entry['table'] ?? null) === 'obras') $oldBranches[] = unserialize(base64_decode($entry['data']), ['allowed_classes' => false]);
        }
        $this->assertSame(45, $oldBranches[0]['id']);
        $this->assertSame(range(1, 7), DB::table('funcao_funcionarios')->orderBy('id')->pluck('id')->all());
        $this->assertSame('DEMO-01', DB::table('funcao_funcionarios')->where('id', 1)->value('codigo'));
        $this->assertSame('NI', DB::table('funcionarios')->where('id', 1)->value('genero'));
    }
}
