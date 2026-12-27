<?php

namespace Tests\Homologacao;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoManutencao;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Homologacao\support\Disputa;
use Tests\TestCase;

/** Duas pessoas tratando o mesmo defeito ao mesmo tempo, em processos separados. */
class DefeitoConcorrenciaMySqlTest extends TestCase
{
    use DatabaseTruncation, Disputa;

    private Company $empresa;
    private User $um;
    private User $dois;
    private Veiculo $veiculo;

    protected function beforeTruncatingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'frota_qa') {
            $this->markTestSkipped('Exige a instância MySQL descartável do executor.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Company::create(['name' => 'Empresa QA fictícia', 'slug' => 'defeitos-qa', 'is_active' => true]);
        CompanyContext::set($this->empresa);
        foreach (['um', 'dois'] as $nome) {
            $this->$nome = User::factory()->create(['type' => 'admin']);
            $this->$nome->companies()->attach($this->empresa, ['role' => 'admin']);
            foreach (['frota', 'frota.defeitos-3d'] as $slug) {
                $m = Module::firstOrCreate(['slug' => $slug], ['name' => $slug, 'route_name' => "admin.{$slug}.index", 'is_active' => true]);
                $this->$nome->modulePermissions()->create(['company_id' => $this->empresa->id, 'module_id' => $m->id, 'can_list' => true, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true]);
            }
        }
        $this->veiculo = Veiculo::create(['company_id' => $this->empresa->id, 'prefixo' => 'QA-1', 'placa' => 'QA00001', 'situacao' => 'Ativo', 'tipo_km' => true]);
    }

    public function test_acoes_simultaneas_no_mesmo_defeito_tem_um_so_resultado(): void
    {
        for ($r = 0; $r < 2; $r++) {
            // Abrir manutenção duas vezes.
            $d = $this->defeito();
            $this->disputar([$this->um, 'defeitos-3d.manutencao', $d, []], [$this->dois, 'defeitos-3d.manutencao', $d, []]);
            $this->assertSame([1, 'em_andamento'], [VeiculoManutencao::where('descricao', 'like', "Defeito 3D #{$d->id}:%")->count(), $d->fresh()->status]);

            // Um resolve e o outro cancela: vale o primeiro, e o segundo é recusado.
            $d = $this->defeito();
            $this->disputar([$this->um, 'defeitos-3d.update', $d, ['_method' => 'PATCH', 'status' => 'resolvido', 'texto' => 'Feito']],
                [$this->dois, 'defeitos-3d.update', $d, ['_method' => 'PATCH', 'status' => 'cancelado', 'texto' => 'Duplicado']], [200, 422]);
            $this->assertSame(1, $d->eventos()->where('tipo', 'situacao')->count());
            $this->assertSame($d->fresh()->status === 'resolvido' ? 'Feito' : 'Duplicado', $d->fresh()->solucao);

            // A manutenção é concluída enquanto outro defeito entra nela: ou entrou e foi resolvido, ou foi recusado.
            [$d, $outro] = [$this->defeito(), $this->defeito()];
            $m = VeiculoManutencao::create(['company_id' => $this->empresa->id, 'veiculo_id' => $this->veiculo->id, 'tipo' => 'Corretiva', 'situacao' => 1, 'descricao' => 'QA']);
            app(\App\Services\Frota\Defeitos\TratamentoDefeitos::class)->usarManutencao($d, $m->id);
            $this->disputar([$this->um, 'manutencoes.update', $m, ['_method' => 'PUT', 'situacao' => 3]], [$this->dois, 'defeitos-3d.manutencao.usar', $outro, ['manutencao_id' => $m->id]]);
            $this->assertSame([3, 'resolvido'], [$m->fresh()->situacao, $d->fresh()->status]);
            $this->assertContains([$outro->fresh()->status, $outro->fresh()->manutencao_id], [['resolvido', $m->id], ['aberto', null]]);
        }
    }

    private function defeito(): Defeito
    {
        return Defeito::create(['company_id' => $this->empresa->id, 'veiculo_id' => $this->veiculo->id, 'tipo' => 'Trinca', 'descricao' => 'QA', 'status' => 'aberto', 'gravidade' => 'alta']);
    }

    private function disputar(array $a, array $b, array $esperado = [302, 302]): void
    {
        $this->assertSame($esperado, $this->race($this->empresa, array_map(fn ($p) => [$p[0], route("admin.frota.{$p[1]}", $p[2]), $p[3]], [$a, $b]), '200|302|422'));
    }
}
