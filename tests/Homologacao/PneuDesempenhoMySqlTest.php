<?php

namespace Tests\Homologacao;

use App\Helpers\CompanyContext;
use App\Models\Frota\Pneu;
use App\Models\Module;
use App\Models\Obra;
use App\Services\Frota\CalculadorCpkPneu;
use App\Services\Frota\Pneus\AvaliadorPneus;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Frota\AdminFrotaTestCase;

/**
 * Volume de referência: 5 mil pneus, 40 mil movimentações, 20 mil inspeções, 40 mil operações no registro e 100 mil medições.
 * Os números medidos estão em docs/pneus-desempenho.md (PNEU_MEDIR=1 mostra os desta execução).
 */
class PneuDesempenhoMySqlTest extends AdminFrotaTestCase
{
    private const INDICES = ['pneus_empresa_situacao_index' => 'pneus', 'quilometragem_veiculo_maior_index' => 'veiculo_quilometragems', 'horimetro_veiculo_maior_index' => 'veiculo_horimetro'];

    public function test_telas_e_avaliacao_atendem_as_metas_no_volume_de_referencia(): void
    {
        $empresa = $this->criarEmpresa('Empresa Alfa');
        $outra = $this->criarEmpresa('Empresa Beta');
        $this->popular($empresa->id, 5000, 1000);
        $this->popular($outra->id, 5000, 100000);
        DB::statement('ANALYZE TABLE pneus, pneu_movimentacoes, pneu_inspecoes, pneu_montagens_ativas, pneu_operacoes, pneu_operacao_itens, veiculo_quilometragems, veiculo_horimetro');

        $usuario = $this->criarUsuario($empresa);
        $modulo = Module::firstOrCreate(['slug' => 'frota.pneus'], ['name' => 'Pneus', 'route_name' => 'admin.frota.pneus.index', 'is_active' => true]);
        $usuario->modulePermissions()->create(['company_id' => $empresa->id, 'module_id' => $modulo->id, 'can_list' => true, 'can_view' => true]);
        CompanyContext::set($empresa);
        $inicio = microtime(true);
        app(AvaliadorPneus::class)->avaliar($empresa->id);
        $avaliacao = (microtime(true) - $inicio) * 1000;

        $veiculos = DB::table('veiculos')->where('company_id', $empresa->id)->pluck('id')->implode(',');
        $consultas = [
            'contagem por situação' => "SELECT situacao, COUNT(*) FROM pneus WHERE company_id = {$empresa->id} AND deleted_at IS NULL GROUP BY situacao",
            'saldo por medida'      => "SELECT medida, COUNT(*) FROM pneus WHERE company_id = {$empresa->id} AND deleted_at IS NULL AND situacao = 'estoque' GROUP BY medida",
            'maior km por veículo'  => "SELECT veiculo_id, MAX(quilometragem_nova) FROM veiculo_quilometragems WHERE veiculo_id IN ({$veiculos}) GROUP BY veiculo_id",
        ];
        $this->comContexto($usuario, $empresa);
        $telas = ['lista' => route('admin.frota.pneus.index'), 'painel' => route('admin.frota.pneus.painel'), 'alertas' => route('admin.frota.pneus.alertas.index'),
            'indicadores' => route('admin.frota.pneus.indicadores.index', ['agrupar' => 'veiculo']), 'diagnostico' => route('admin.frota.pneus.diagnostico.index'), 'registro' => route('admin.frota.pneus.registro.index')];
        $primeiros = Pneu::orderBy('id')->limit(500)->get();
        $medir = fn () => array_map(fn ($sql) => $this->p95(fn () => DB::select($sql)), $consultas)
            + array_map(fn ($url) => $this->p95(fn () => $this->get($url)->assertOk(), 12), $telas)
            + ['CPK de 500 pneus' => $this->p95(fn () => app(CalculadorCpkPneu::class)->emLote($primeiros), 8)];

        $com = $medir();
        // As mesmas telas com uma filial ativa, que tem metade dos pneus e dos veículos.
        $filial = Obra::create(['company_id' => $empresa->id, 'nome_fantasia' => 'Filial A']);
        $usuario->obras()->attach($filial->id);
        foreach (['pneus', 'veiculos'] as $tabela) {
            DB::table($tabela)->where('company_id', $empresa->id)->whereRaw('id % 2 = 0')->update(['obra_id' => $filial->id]);
        }
        $this->withSession(['current_obra_id' => $filial->id]);
        $naFilial = array_map(fn ($url) => $this->p95(fn () => $this->get($url)->assertOk(), 12), $telas);
        $this->withSession(['current_obra_id' => null]);
        $chaves = array_map(fn ($sql) => DB::select("EXPLAIN {$sql}")[0], $consultas);
        if (getenv('PNEU_MEDIR')) {
            [$esconder, $mostrar] = DB::connection()->isMaria() ? ['IGNORED', 'NOT IGNORED'] : ['INVISIBLE', 'VISIBLE'];
            foreach (self::INDICES as $nome => $tabela) {
                DB::statement("ALTER TABLE {$tabela} ALTER INDEX {$nome} {$esconder}");
            }
            $sem = $medir();
            foreach (self::INDICES as $nome => $tabela) {
                DB::statement("ALTER TABLE {$tabela} ALTER INDEX {$nome} {$mostrar}");
            }
            foreach ($com as $nome => $ms) {
                fwrite(STDERR, sprintf("MEDIDA %-24s sem %7.1f ms | com %7.1f ms | %s\n", $nome, $sem[$nome], $ms, isset($chaves[$nome]) ? $chaves[$nome]->key.' '.$chaves[$nome]->Extra : ''));
            }
            foreach ($naFilial as $nome => $ms) {
                fwrite(STDERR, sprintf("MEDIDA %-24s na filial %7.1f ms\n", $nome, $ms));
            }
            fwrite(STDERR, sprintf("MEDIDA avaliacao completa %.0f ms\n", $avaliacao));
        }

        $this->assertSame('pneus_empresa_situacao_index', $chaves['contagem por situação']->key);
        $this->assertSame('pneus_empresa_situacao_index', $chaves['saldo por medida']->key);
        $this->assertSame('quilometragem_veiculo_maior_index', $chaves['maior km por veículo']->key);
        foreach ($chaves as $nome => $plano) {
            $this->assertStringContainsString('Using index', $plano->Extra, "{$nome} deveria ser respondida só pelo índice");
        }
        foreach (array_keys($telas) as $tela) {
            $this->assertLessThan(1500, $com[$tela], "Tela {$tela} acima da meta");
            $this->assertLessThan(1500, $naFilial[$tela], "Tela {$tela} acima da meta com filial ativa");
        }
        $this->assertLessThan(60000, $avaliacao);
    }

    private function p95(callable $acao, int $vezes = 20): float
    {
        $acao();
        $tempos = [];
        for ($i = 0; $i < $vezes; $i++) {
            $inicio = hrtime(true);
            $acao();
            $tempos[] = (hrtime(true) - $inicio) / 1e6;
        }
        sort($tempos);

        return $tempos[(int) ceil($vezes * 0.95) - 1];
    }

    private function popular(int $empresa, int $pneus, int $base): void
    {
        DB::statement('SET SESSION '.(DB::connection()->isMaria() ? 'max_recursive_iterations' : 'cte_max_recursion_depth').' = 100000');
        $seq = fn (int $n) => "WITH RECURSIVE s(n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM s WHERE n < {$n}) SELECT";
        $modelo = $this->criarVeiculo(\App\Models\Company::find($empresa), ['config_pneus' => 'caminhao_toco', 'tipo_km' => true, 'tipo_hr' => false]);
        $linha = collect((array) DB::table('veiculos')->find($modelo->id))->except('id')->filter(fn ($v) => $v !== null)->all();
        DB::table('veiculos')->insert(array_map(fn ($i) => array_merge($linha, ['prefixo' => "V{$base}-{$i}", 'placa' => 'T'.substr(md5("{$base}{$i}"), 0, 6)]), range(1, 199)));
        $ids = DB::table('veiculos')->where('company_id', $empresa)->orderBy('id')->pluck('id');
        $v0 = $ids->first();
        $this->assertSame(199, $ids->last() - $v0, 'os ids dos veículos precisam ser seguidos');

        DB::insert("INSERT INTO pneus (company_id, numero_fogo, medida, dot, situacao, vida_atual, valor_compra, created_at, updated_at) {$seq($pneus)}
            {$empresa}, CONCAT('F', LPAD(n, 6, '0')), IF(n % 3, '275/80 R22.5', '225/75 R16'), '0125', IF(n <= 1200, 'montado', IF(n % 10 = 0, 'sucata', 'estoque')), n % 3, 1900, NOW(), NOW() FROM s");
        $p0 = DB::table('pneus')->where('company_id', $empresa)->min('id');
        // Quatro ciclos de montagem por pneu; nos 1.200 primeiros, o último fica aberto.
        DB::insert("INSERT INTO pneu_movimentacoes (company_id, pneu_id, tipo, veiculo_id, posicao, medicao, medicao_tipo, data, created_at, updated_at) {$seq($pneus * 8)}
            {$empresa}, {$p0} + (n - 1) DIV 8, IF(n % 2, 'montagem', 'desmontagem'), {$v0} + ((n - 1) DIV 8) % 200, '1E', 1000 * ((n - 1) % 8), 'km', DATE_ADD('2026-01-01', INTERVAL ((n - 1) % 8) * 30 DAY), NOW(), NOW()
            FROM s WHERE NOT ((n - 1) DIV 8 < 1200 AND n % 8 = 0)");
        DB::insert("INSERT INTO pneu_inspecoes (company_id, pneu_id, data, sulco_mm, pressao_psi, created_at, updated_at) {$seq($pneus * 4)}
            {$empresa}, {$p0} + (n - 1) DIV 4, DATE_ADD('2026-03-01', INTERVAL ((n - 1) % 4) * 60 DAY), 2 + n % 12, 100, NOW(), NOW() FROM s");
        DB::insert("INSERT INTO pneu_montagens_ativas (company_id, pneu_id, veiculo_id, posicao, movimentacao_id, montado_em, created_at, updated_at)
            SELECT {$empresa}, p.id, {$v0} + (p.id - {$p0}) % 200, ELT(1 + (p.id - {$p0}) DIV 200, '1E', '1D', '2EE', '2EI', '2DI', '2DE'), (SELECT MAX(m.id) FROM pneu_movimentacoes m WHERE m.pneu_id = p.id), '2026-07-01', NOW(), NOW()
            FROM pneus p WHERE p.company_id = {$empresa} AND p.situacao = 'montado'");
        DB::insert("INSERT INTO pneu_operacoes (company_id, tipo, origem, veiculo_id, created_at, updated_at)
            SELECT company_id, tipo, 'painel', veiculo_id, created_at, updated_at FROM pneu_movimentacoes WHERE company_id = {$empresa} ORDER BY id");
        DB::insert("INSERT INTO pneu_operacao_itens (operacao_id, pneu_id, antes, depois)
            SELECT o.id, {$p0} + (o.id - x.menor) % {$pneus}, JSON_OBJECT('situacao', 'estoque'), JSON_OBJECT('situacao', 'montado', 'veiculo_id', o.veiculo_id)
            FROM pneu_operacoes o JOIN (SELECT MIN(id) AS menor FROM pneu_operacoes WHERE company_id = {$empresa}) x WHERE o.company_id = {$empresa}");
        DB::insert("INSERT INTO veiculo_quilometragems (company_id, veiculo_id, quilometragem_atual, quilometragem_nova, data_quilometragem, created_at, updated_at) {$seq(50000)}
            {$empresa}, {$v0} + n % 200, n, n, DATE_ADD('2024-01-01', INTERVAL n MINUTE), NOW(), NOW() FROM s");
    }
}
