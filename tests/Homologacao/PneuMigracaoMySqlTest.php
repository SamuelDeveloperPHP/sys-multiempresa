<?php

namespace Tests\Homologacao;

use App\Helpers\CompanyContext;
use App\Models\Frota\Pneu;
use App\Models\Frota\Veiculo;
use App\Services\Frota\PneuOperationService;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Tests\TestCase;

/** Sobe a versão atual em cima de um banco antigo com pneus, desfaz e sobe de novo, em um banco só deste teste. */
class PneuMigracaoMySqlTest extends TestCase
{
    private const BANCO = 'pneus_migracao';

    /** Primeira migration que exige dados de pneus consistentes. Em produção desde 24/11/2026. */
    private const RESERVA = '2026_11_24_000002_harden_pneu_operations.php';

    private const ANTIGAS = [
        'pneus' => ['id', 'company_id', 'numero_fogo', 'medida', 'vida_atual', 'valor_compra', 'situacao', 'deleted_at'],
        'pneu_movimentacoes' => ['id', 'company_id', 'pneu_id', 'tipo', 'veiculo_id', 'posicao', 'posicao_anterior', 'medicao', 'medicao_tipo', 'data', 'valor', 'vida_resultante'],
        'pneu_inspecoes' => ['id', 'company_id', 'pneu_id', 'veiculo_id', 'data', 'sulco_mm', 'pressao_psi'],
        'veiculos' => ['id', 'company_id', 'obra_id', 'prefixo', 'config_pneus'],
    ];

    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'frota_qa') {
            $this->markTestSkipped('Exige a instância MySQL descartável do executor.');
        }
        $c = DB::connection()->getConfig();
        $this->pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('DROP DATABASE IF EXISTS '.self::BANCO);
        $this->pdo->exec('CREATE DATABASE '.self::BANCO.' CHARACTER SET utf8mb4');
        // url vazia: a do executor traz o nome do outro banco dentro.
        config(['database.connections.'.self::BANCO => ['url' => null, 'database' => self::BANCO] + array_intersect_key($c, array_flip(['host', 'port', 'username', 'password'])) + config('database.connections.mysql'),
            'database.default' => self::BANCO, 'mail.default' => 'array']);
        $this->assertSame(self::BANCO, DB::connection()->getDatabaseName());
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            $this->pdo->exec('DROP DATABASE IF EXISTS '.self::BANCO);
        }
        parent::tearDown();
    }

    public function test_atualiza_um_banco_antigo_sem_perder_dados_e_volta_atras(): void
    {
        $todas = collect(glob(database_path('migrations/*.php')))->sort()->values();
        [$antes, $resto] = $todas->partition(fn ($m) => strcmp(basename($m), self::RESERVA) < 0);
        [$reserva, $novas] = [$resto->take(1), $resto->slice(1)];
        $this->assertSame(self::RESERVA, basename($reserva->first()));

        $this->migrar($antes);
        [$empresa, $filial, $veiculo] = $this->empresaSemPneus();

        // Banco em uso, ainda sem pneus.
        $this->migrar($reserva);
        $this->migrar($novas);
        $this->assertSame([0, 0], [DB::table('pneu_montagens_ativas')->count(), DB::table('pneus')->count()]);
        $this->desfazer($novas->count());
        $this->desfazer(1);
        $this->assertFalse(Schema::hasTable('pneu_montagens_ativas'));

        // Dados que a migration não aceita: ela para antes de mudar e diz quais são.
        $id = $this->pneusAntigos($empresa, $veiculo);
        $retrato = $this->retrato();
        DB::table('pneus')->where('id', $id['estoque'])->update(['numero_fogo' => 'MONTADO', 'deleted_at' => '2026-01-01 00:00:00']);
        $this->recusa($reserva, "\"MONTADO\" na empresa {$empresa} (pneus de id {$id['montado']},{$id['estoque']})");
        DB::table('pneus')->where('id', $id['estoque'])->update(['numero_fogo' => 'ESTOQUE', 'deleted_at' => null]);
        DB::table('pneu_movimentacoes')->where('pneu_id', $id['rodiziado'])->where('tipo', 'rodizio')->update(['posicao' => '1E']);
        $this->recusa($reserva, "veículo de id {$veiculo}, posição 1E (pneus de id {$id['montado']},{$id['rodiziado']})");
        DB::table('pneu_movimentacoes')->where('pneu_id', $id['rodiziado'])->where('tipo', 'rodizio')->update(['posicao' => '2D']);
        $this->assertEquals($retrato, $this->retrato());

        // O caminho da produção: a reserva já aplicada e o restante em uma atualização só.
        $this->migrar($reserva);
        $this->migrar($novas);
        $this->conferir($retrato, $id, $empresa, $filial, $veiculo);

        // Com o sistema novo já em uso, volta à versão anterior e sobe de novo.
        CompanyContext::set(\App\Models\Company::findOrFail($empresa));
        app(PneuOperationService::class)->inspecionar(Pneu::findOrFail($id['montado']), ['data' => '2026-12-01', 'sulco_mm' => 1.2], null);
        $this->assertGreaterThan(0, DB::table('pneu_alertas')->count());
        $retrato = $this->retrato();
        $this->desfazer($novas->count());
        $this->assertEquals($retrato, $this->retrato());
        $this->assertSame(2, DB::table('pneu_montagens_ativas')->count());
        $this->migrar($novas);
        $this->conferir($retrato, $id, $empresa, $filial, $veiculo);

        // E o sistema opera os pneus antigos.
        app(PneuOperationService::class)->trocar(Veiculo::findOrFail($veiculo), $id['estoque'], '1E', '2026-12-02', 9000, 'recapadora', null, null);
        $this->assertSame(['recapadora', 'montado'], [Pneu::find($id['montado'])->situacao, Pneu::find($id['estoque'])->situacao]);
        $this->assertSame([], app(DiagnosticoPneus::class)->listar($empresa)->all());
    }

    private function conferir(array $retrato, array $id, int $empresa, int $filial, int $veiculo): void
    {
        $this->assertEquals($retrato, $this->retrato(), 'A atualização mudou dados antigos.');
        $this->assertEquals([[$id['montado'], $veiculo, '1E'], [$id['rodiziado'], $veiculo, '2D']],
            DB::table('pneu_montagens_ativas')->orderBy('pneu_id')->get()->map(fn ($m) => [$m->pneu_id, $m->veiculo_id, $m->posicao])->all());
        $this->assertEquals([$id['montado'] => $filial, $id['rodiziado'] => $filial], DB::table('pneus')->whereNotNull('obra_id')->pluck('obra_id', 'id')->all());
        $this->assertSame([], app(DiagnosticoPneus::class)->listar($empresa)->all());
        $this->assertSame(0, Artisan::call('frota:alertar-pneus', ['--dry-run' => true, '--empresa' => $empresa]), Artisan::output());
    }

    /** @param  \Illuminate\Support\Collection<int, string>  $arquivos */
    private function migrar($arquivos): void
    {
        $this->assertSame(0, Artisan::call('migrate', ['--database' => self::BANCO, '--path' => $arquivos->values()->all(), '--realpath' => true, '--force' => true]), Artisan::output());
    }

    private function desfazer(int $quantas): void
    {
        $this->assertSame($quantas, DB::table('migrations')->where('batch', DB::table('migrations')->max('batch'))->count());
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--database' => self::BANCO, '--force' => true]), Artisan::output());
    }

    private function recusa($arquivos, string $trecho): void
    {
        try {
            $this->migrar($arquivos);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($trecho, $e->getMessage());
            $this->assertFalse(Schema::hasTable('pneu_montagens_ativas'));
            $this->assertFalse(Schema::hasIndex('pneus', 'pneus_company_numero_fogo_unique'));

            return;
        }
        $this->fail('A migration deveria ter parado.');
    }

    private function retrato(): array
    {
        return array_map(fn ($t) => DB::table($t)->orderBy('id')->get(self::ANTIGAS[$t])->all(), array_combine($t = array_keys(self::ANTIGAS), $t));
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function empresaSemPneus(): array
    {
        $agora = ['created_at' => now(), 'updated_at' => now()];
        $empresa = DB::table('companies')->insertGetId(['name' => 'Empresa antiga fictícia', 'slug' => 'antiga', 'is_active' => 1] + $agora);
        $filial = DB::table('obras')->insertGetId(['company_id' => $empresa, 'nome_fantasia' => 'Filial antiga'] + $agora);
        $veiculo = DB::table('veiculos')->insertGetId(['company_id' => $empresa, 'obra_id' => $filial, 'prefixo' => 'ANT-1', 'placa' => 'ANT1A11', 'situacao' => 'Ativo', 'tipo_km' => 1, 'config_pneus' => 'passeio_4x2'] + $agora);
        // Os menus novos entram embaixo deste.
        $frota = DB::table('modules')->insertGetId(['slug' => 'frota', 'name' => 'Frota', 'is_active' => 1] + $agora);
        DB::table('modules')->insert(['slug' => 'frota.pneus', 'name' => 'Pneus', 'route_name' => 'admin.frota.pneus.index', 'parent_id' => $frota, 'is_active' => 1] + $agora);

        return [$empresa, $filial, $veiculo];
    }

    /** Um pneu em cada situação, gravado como a versão antiga gravava. @return array<string, int> */
    private function pneusAntigos(int $empresa, int $veiculo): array
    {
        $eventos = [
            'montado'    => [['montagem', '1E', 1000]],
            'rodiziado'  => [['montagem', '1D', 1000], ['rodizio', '2D', 3000]],
            'estoque'    => [['montagem', '2E', 1000], ['desmontagem', '2E', 2000]],
            'recapadora' => [['montagem', '2E', 2000], ['desmontagem', '2E', 4000], ['recapagem', null, null], ['montagem', '2E', 4000], ['desmontagem', '2E', 6000]],
            'conserto'   => [['montagem', '2E', 6000], ['desmontagem', '2E', 7000]],
            'sucata'     => [['montagem', '2E', 7000], ['desmontagem', '2E', 8000], ['sucateamento', null, null]],
        ];
        $id = [];
        foreach ($eventos as $nome => $lista) {
            $recapado = in_array('recapagem', array_column($lista, 0), true) ? 1 : 0;
            $id[$nome] = DB::table('pneus')->insertGetId(['company_id' => $empresa, 'numero_fogo' => strtoupper($nome), 'medida' => '225/75 R16', 'vida_atual' => $recapado,
                'valor_compra' => 900, 'situacao' => $nome === 'rodiziado' ? 'montado' : $nome]);
            foreach ($lista as $dia => [$tipo, $posicao, $medicao]) {
                DB::table('pneu_movimentacoes')->insert(['company_id' => $empresa, 'pneu_id' => $id[$nome], 'tipo' => $tipo, 'veiculo_id' => $posicao ? $veiculo : null, 'posicao' => $posicao,
                    'posicao_anterior' => $tipo === 'rodizio' ? '1D' : null, 'medicao' => $medicao, 'medicao_tipo' => $medicao ? 'km' : null, 'data' => '2026-0'.($dia + 1).'-10',
                    'valor' => $tipo === 'recapagem' ? 450 : null, 'vida_resultante' => $tipo === 'recapagem' ? 1 : null]);
            }
            DB::table('pneu_inspecoes')->insert(['company_id' => $empresa, 'pneu_id' => $id[$nome], 'data' => '2026-01-12', 'sulco_mm' => 9.5, 'pressao_psi' => 80]);
        }

        return $id;
    }
}
