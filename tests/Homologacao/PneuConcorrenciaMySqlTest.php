<?php

namespace Tests\Homologacao;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Frota\Pneu;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\Obra;
use App\Models\User;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Homologacao\support\Disputa;
use Tests\TestCase;

/** Duas requisições reais, em processos separados, disputando os mesmos pneus. */
class PneuConcorrenciaMySqlTest extends TestCase
{
    use DatabaseTruncation, Disputa;

    private const RODADAS = 2;

    private Company $empresa;
    private User $um;
    private User $dois;
    private PneuOperationService $operacoes;
    private int $serie = 0;

    protected function beforeTruncatingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'frota_qa') {
            $this->markTestSkipped('Exige a instância MySQL descartável do executor.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->empresa = Company::create(['name' => 'Empresa QA fictícia', 'slug' => 'pneus-qa', 'is_active' => true]);
        CompanyContext::set($this->empresa);
        $modulos = [];
        foreach (['pneus', 'veiculos'] as $m) {
            $modulos[] = Module::firstOrCreate(['slug' => "frota.{$m}"], ['name' => $m, 'route_name' => "admin.frota.{$m}.index", 'is_active' => true]);
        }
        foreach (['um', 'dois'] as $nome) {
            $this->$nome = User::factory()->create(['type' => 'admin']);
            $this->$nome->companies()->attach($this->empresa, ['role' => 'admin']);
            foreach ($modulos as $m) {
                $this->$nome->modulePermissions()->create(['company_id' => $this->empresa->id, 'module_id' => $m->id, 'can_list' => true, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true]);
            }
        }
        $this->operacoes = app(PneuOperationService::class);
    }

    public function test_montagens_e_trocas_simultaneas_tem_um_so_vencedor(): void
    {
        for ($r = 0; $r < self::RODADAS; $r++) {
            // O mesmo pneu em veículos diferentes.
            [$a, $b, $p] = [$this->veiculo(), $this->veiculo(), $this->pneu()];
            $this->disputar([$this->um, 'veiculos.pneus.montar', $a, ['pneu_id' => $p->id, 'posicao' => '1E']], [$this->dois, 'veiculos.pneus.montar', $b, ['pneu_id' => $p->id, 'posicao' => '1E']]);
            $this->assertSame([1, 1, 'montado'], [$this->vagas(['pneu_id' => $p->id]), $this->eventos([$p], 'montagem'), $p->fresh()->situacao]);

            // Pneus diferentes na mesma posição.
            [$v, $p, $q] = [$this->veiculo(), $this->pneu(), $this->pneu()];
            $this->disputar([$this->um, 'veiculos.pneus.montar', $v, ['pneu_id' => $p->id, 'posicao' => '1E']], [$this->dois, 'veiculos.pneus.montar', $v, ['pneu_id' => $q->id, 'posicao' => '1E']]);
            $this->assertSame([1, 1], [$this->vagas(['veiculo_id' => $v->id]), $this->eventos([$p, $q], 'montagem')]);
            $this->assertEqualsCanonicalizing(['montado', 'estoque'], [$p->fresh()->situacao, $q->fresh()->situacao]);

            // Duas trocas na mesma posição: a segunda troca o pneu que a primeira acabou de montar.
            [$v, $p, $q, $s] = [$this->veiculo(), $this->pneu(), $this->pneu(), $this->pneu()];
            $this->montar($v, $p, '1E');
            $this->disputar([$this->um, 'veiculos.pneus.trocar', $v, ['pneu_id' => $q->id, 'posicao' => '1E']], [$this->dois, 'veiculos.pneus.trocar', $v, ['pneu_id' => $s->id, 'posicao' => '1E']]);
            $this->assertSame(1, $this->vagas(['veiculo_id' => $v->id]));
            $this->assertSame($this->eventos([$p, $q, $s], 'montagem') - 1, $this->eventos([$p, $q, $s], 'desmontagem'));
        }
        $this->semContradicoes();
    }

    public function test_acoes_opostas_no_mesmo_pneu_nao_se_misturam(): void
    {
        for ($r = 0; $r < self::RODADAS; $r++) {
            // Desmontagem com rodízio.
            [$v, $p] = [$this->veiculo(), $this->pneu()];
            $this->montar($v, $p, '1E');
            $this->disputar([$this->um, 'veiculos.pneus.desmontar', $v, ['pneu_id' => $p->id]], [$this->dois, 'veiculos.pneus.rodiziar', $v, ['pneu_id' => $p->id, 'nova_posicao' => '1D']]);
            $this->assertSame([0, 1, 'estoque'], [$this->vagas(['pneu_id' => $p->id]), $this->eventos([$p], 'desmontagem'), $p->fresh()->situacao]);

            // Recapagem com sucateamento: nunca volta ao estoque depois de sucateado.
            $p = $this->pneu('recapadora');
            $this->disputar([$this->um, 'pneus.recapar', $p, ['valor' => 500]], [$this->dois, 'pneus.sucatear', $p, []]);
            $this->assertSame(['sucata', 1], [$p->fresh()->situacao, $this->eventos([$p], 'sucateamento')]);
            $this->assertSame($p->fresh()->vida_atual, $this->eventos([$p], 'recapagem'));

            // Exclusão com montagem: ou foi excluído, ou está montado.
            [$v, $p] = [$this->veiculo(), $this->pneu()];
            $this->disputar([$this->um, 'pneus.destroy', $p, ['_method' => 'DELETE']], [$this->dois, 'veiculos.pneus.montar', $v, ['pneu_id' => $p->id, 'posicao' => '1E']]);
            $excluido = Pneu::withTrashed()->find($p->id)->trashed();
            $this->assertSame($excluido ? 0 : 1, $this->vagas(['pneu_id' => $p->id]));

            // Remoção do veículo com montagem.
            [$v, $p] = [$this->veiculo(), $this->pneu()];
            // Aqui 404 é a resposta certa para a montagem que chega depois: a página do veículo não existe mais.
            $respostas = $this->enviar([[$this->um, 'veiculos.destroy', $v, ['_method' => 'DELETE']], [$this->dois, 'veiculos.pneus.montar', $v, ['pneu_id' => $p->id, 'posicao' => '1E']]], '302|404');
            $this->assertContains($respostas, [[302, 302], [302, 404]]);
            $this->assertSame(Veiculo::withTrashed()->find($v->id)->trashed() ? 0 : 1, $this->vagas(['pneu_id' => $p->id]));
        }
        $this->semContradicoes();
    }

    public function test_reenvio_simultaneo_registra_uma_vez(): void
    {
        for ($r = 0; $r < self::RODADAS; $r++) {
            [$v, $p, $chave] = [$this->veiculo(), $this->pneu(), (string) Str::uuid()];
            $pedido = [$this->um, 'veiculos.pneus.montar', $v, ['pneu_id' => $p->id, 'posicao' => '1E', 'chave' => $chave]];
            $this->disputar($pedido, $pedido);
            $this->assertSame([1, 1], [$this->eventos([$p], 'montagem'), DB::table('pneu_operacoes')->where('chave', $chave)->count()]);

            // Inspeção não muda a situação: só a chave impede o registro em dobro.
            $pedido = [$this->um, 'pneus.inspecionar', $p, ['sulco_mm' => 9, 'chave' => (string) Str::uuid()]];
            $this->disputar($pedido, $pedido);
            $this->assertSame(1, $p->inspecoes()->count());
        }
        $this->semContradicoes();
    }

    /** Quem chegar primeiro, o pneu termina na filial do veículo. */
    public function test_veiculo_que_muda_de_filial_durante_uma_operacao_leva_o_pneu(): void
    {
        [$a, $b] = array_map(fn ($nome) => Obra::create(['company_id' => $this->empresa->id, 'nome_fantasia' => $nome]), ['Filial A', 'Filial B']);
        $mudar = fn (Veiculo $v) => [$this->um, 'veiculos.update', $v, ['_method' => 'PUT', 'prefixo' => $v->prefixo, 'tipo_km' => true, 'obra_id' => $b->id]];
        for ($r = 0; $r < self::RODADAS; $r++) {
            // Com uma montagem no mesmo veículo.
            [$v, $montado, $p] = [$this->veiculo(), $this->pneu(), $this->pneu()];
            $v->update(['obra_id' => $a->id]);
            $this->montar($v, $montado, '1E');
            $this->disputar($mudar($v), [$this->dois, 'veiculos.pneus.montar', $v, ['pneu_id' => $p->id, 'posicao' => '1D']]);
            $this->assertSame([$b->id, $b->id, $b->id, 2], [$v->fresh()->obra_id, $montado->fresh()->obra_id, $p->fresh()->obra_id, $this->vagas(['veiculo_id' => $v->id])]);

            // Com uma inspeção, que bloqueia o pneu antes do veículo.
            [$v, $p] = [$this->veiculo(), $this->pneu()];
            $v->update(['obra_id' => $a->id]);
            $this->montar($v, $p, '1E');
            $this->disputar($mudar($v), [$this->dois, 'pneus.inspecionar', $p, ['sulco_mm' => 9]]);
            $this->assertSame([$b->id, $b->id, 1], [$v->fresh()->obra_id, $p->fresh()->obra_id, $p->inspecoes()->count()]);
        }
        $this->semContradicoes();
    }

    private function disputar(array ...$pedidos): void
    {
        $this->assertSame([302, 302], $this->enviar($pedidos, '302'));
    }

    private function enviar(array $pedidos, string $aceitos): array
    {
        return $this->race($this->empresa, array_map(fn ($p) => [$p[0], route("admin.frota.{$p[1]}", $p[2]), $p[3] + ['data' => '2026-12-26']], $pedidos), $aceitos);
    }

    /** Toda operação gravada tem registro, e nenhum pneu ficou em estado impossível. */
    private function semContradicoes(): void
    {
        $this->assertSame([], app(DiagnosticoPneus::class)->listar($this->empresa->id)->whereNotIn('tipo', ['numero_parecido'])->all());
        $this->assertSame(0, DB::table('pneu_operacoes')->whereNull('resultado')->count());
    }

    private function veiculo(): Veiculo
    {
        $n = ++$this->serie;

        return Veiculo::create(['company_id' => $this->empresa->id, 'prefixo' => "QA-{$n}", 'placa' => sprintf('QA%05d', $n), 'situacao' => 'Ativo', 'tipo_km' => true, 'config_pneus' => 'passeio_4x2']);
    }

    private function pneu(string $situacao = 'estoque'): Pneu
    {
        return Pneu::create(['company_id' => $this->empresa->id, 'numero_fogo' => 'QA-'.(++$this->serie), 'medida' => '225/75 R16', 'situacao' => $situacao, 'vida_atual' => 0]);
    }

    private function montar(Veiculo $v, Pneu $p, string $posicao): void
    {
        $this->operacoes->montar($v, $p->id, $posicao, '2026-12-20', 100, null);
    }

    private function vagas(array $onde): int
    {
        return DB::table('pneu_montagens_ativas')->where($onde)->count();
    }

    private function eventos(array $pneus, string $tipo): int
    {
        return DB::table('pneu_movimentacoes')->whereIn('pneu_id', array_column(array_map(fn ($p) => ['id' => $p->id], $pneus), 'id'))->where('tipo', $tipo)->count();
    }
}
