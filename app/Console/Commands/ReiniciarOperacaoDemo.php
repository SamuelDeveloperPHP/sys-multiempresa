<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Funcionario;
use Database\Seeders\FuncionariosDemonstracaoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ReiniciarOperacaoDemo extends Command
{
    protected $signature = 'demo:reiniciar-operacao {--company= : Empresa que receberá os cadastros fictícios} {--execute : Zera os dados operacionais após backup completo privado}';
    protected $description = 'Reinicia o ambiente de demonstração local, preservando empresas, usuários, autenticação e permissões';

    public function handle(FuncionariosDemonstracaoSeeder $seeder): int
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->error('Disponível somente em ambiente local/teste.');
            return self::FAILURE;
        }
        $companyId = filter_var($this->option('company'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$companyId || !Company::find($companyId)) {
            $this->error('Informe --company com uma empresa existente.');
            return self::INVALID;
        }
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql && (DB::connection()->getDatabaseName() !== 'sys_engeativos' || !in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost']))) {
            throw new RuntimeException('O reset deste projeto exige o banco local sys_engeativos.');
        }
        $tables = Schema::getTableListing($mysql ? DB::connection()->getDatabaseName() : null, false);
        $clear = array_values(array_filter($tables, fn($table) => preg_match('/^(estoque_|veiculo|pneu|marca_maquinas$|modelo_maquinas$|tipos_veiculos$|combustive|fornecedor|funcionario|funcao_funcionarios$|anexos_funcionarios|obras$|obra_user$|access_group_obra$|user_funcionario$|tcpo_|jobs$|job_batches$|failed_jobs$|cache$|cache_locks$|sincronizacaos$|sync_logs$)/', $table)));
        foreach ($tables as $table) if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) throw new RuntimeException('Tabela inesperada.');
        $columns = [];
        $detach = [];
        $credentials = [];
        foreach ($tables as $table) {
            $columns[$table] = Schema::getColumns($table);
            $names = array_column($columns[$table], 'name');
            if (in_array('authenticatable_type', $names) && in_array('authenticatable_id', $names)) $credentials[] = $table;
            if (in_array($table, $clear)) continue;
            // An empty dependent table has no references to detach; keep issued evidence protected.
            if (!DB::table($table)->exists()) continue;
            foreach (Schema::getForeignKeys($table) as $fk) {
                if (!in_array($fk['foreign_table'], $clear)) continue;
                foreach ($fk['columns'] as $column) {
                    $definition = collect($columns[$table])->firstWhere('name', $column);
                    if (!$definition['nullable']) throw new RuntimeException('Dependência obrigatória fora do escopo: '.$table.'.'.$column);
                    $detach[$table][] = $column;
                }
            }
        }
        $this->info('Banco: '.DB::connection()->getDatabaseName().'; empresa do mock: '.$companyId.'.');
        $this->table(['Tabela operacional a zerar', 'Registros'], array_map(fn($table) => [$table, DB::table($table)->count()], $clear));
        if (!$this->option('execute')) {
            $this->info('Simulação. Nenhum dado alterado.');
            return self::SUCCESS;
        }
        if ($mysql) $this->validateLegacySeed($seeder, $companyId);
        $backup = 'demo-backups/operacao-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.jsonl.gz';
        Storage::disk('local')->makeDirectory('demo-backups');
        $path = Storage::disk('local')->path($backup);
        $stream = gzopen($path, 'wb6');
        if (!$stream) throw new RuntimeException('Não foi possível abrir o backup.');
        $expected = [];
        $write = static function (array $value) use ($stream): void {
            $line = json_encode($value, JSON_THROW_ON_ERROR)."\n";
            if (gzwrite($stream, $line) !== strlen($line)) throw new RuntimeException('Falha ao gravar backup.');
        };
        try {
            $write(['database' => DB::connection()->getDatabaseName(), 'created_at' => now()->toIso8601String(), 'clear' => $clear]);
            foreach ($tables as $table) {
                $expected[$table] = 0;
                if ($mysql) $write(['schema' => $table, 'ddl' => array_values((array)DB::selectOne('SHOW CREATE TABLE `'.$table.'`'))[1]]);
                $save = function ($rows) use ($table, $write, &$expected): void {
                    foreach ($rows as $row) {
                    // Base64 preserva também bytes de credenciais/colunas binárias no backup.
                    $write(['table' => $table, 'data' => base64_encode(serialize((array)$row))]);
                    $expected[$table]++;
                    }
                };
                if (in_array('id', array_column($columns[$table], 'name'))) DB::table($table)->chunkById(1000, $save);
                else $save(DB::table($table)->cursor());
            }
            $write(['counts' => $expected]);
        } finally {
            gzclose($stream);
        }
        $verify = gzopen($path, 'rb');
        $actual = array_fill_keys($tables, 0);
        while (($line = gzgets($verify)) !== false) {
            $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (isset($entry['table'])) $actual[$entry['table']]++;
        }
        gzclose($verify);
        if ($expected !== $actual) throw new RuntimeException('Verificação do backup falhou.');
        $this->info('Backup completo verificado: '.$path);

        // Constraints desligadas somente nesta conexão durante a troca integral do conjunto.
        // Não se usa TRUNCATE: a limpeza e o mock permanecem na mesma transação.
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($clear, $detach, $credentials, $seeder, $companyId) {
                foreach ($detach as $table => $fields) foreach ($fields as $field) DB::table($table)->update([$field => null]);
                foreach ($credentials as $table) DB::table($table)->whereIn('authenticatable_type', [Funcionario::class, (new Funcionario)->getMorphClass()])->delete();
                foreach ($clear as $table) DB::table($table)->delete();
                $seeder->seedForCompany($companyId, true);
                if (DB::table('obras')->orderBy('id')->pluck('id')->all() !== [1, 2, 3]) throw new RuntimeException('IDs de filiais inválidos.');
                if (DB::table('funcionarios')->orderBy('id')->pluck('id')->all() !== range(1, 21)) throw new RuntimeException('IDs de funcionários inválidos.');
                $counts = DB::table('funcionarios')->selectRaw('id_obra, COUNT(*) as total')->groupBy('id_obra')->orderBy('id_obra')->pluck('total')->all();
                if ($counts !== [7, 7, 7]) throw new RuntimeException('Distribuição inválida.');
                foreach ($clear as $table) foreach (Schema::getForeignKeys($table) as $fk) {
                    if (count($fk['columns']) !== 1) continue;
                    $field = $fk['columns'][0];
                    $foreign = $fk['foreign_columns'][0];
                    $orphan = DB::table($table.' as child')->leftJoin($fk['foreign_table'].' as parent', 'child.'.$field, '=', 'parent.'.$foreign)->whereNotNull('child.'.$field)->whereNull('parent.'.$foreign)->exists();
                    if ($orphan) throw new RuntimeException('Referência inválida após mock: '.$table.'.'.$field);
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        if ($mysql) foreach ($clear as $table) {
            if (collect($columns[$table])->contains(fn($column) => $column['auto_increment'])) DB::statement('ALTER TABLE `'.$table.'` AUTO_INCREMENT = '.(((int)DB::table($table)->max('id')) + 1));
        }
        $this->info('Operação reiniciada. Filiais 1–3, funcionários 1–21, sete por filial. Estoque e veículos vazios.');
        return self::SUCCESS;
    }

    /** Valida defaults e limites reais sem alterar os cadastros permanentes. */
    private function validateLegacySeed(FuncionariosDemonstracaoSeeder $seeder, int $companyId): void
    {
        $temporary = [];
        try {
            foreach (['obras', 'funcionarios_setor', 'funcao_funcionarios', 'funcionarios'] as $table) {
                $ddl = array_values((array)DB::selectOne('SHOW CREATE TABLE `'.$table.'`'))[1];
                $ddl = preg_replace('/^CREATE TABLE/', 'CREATE TEMPORARY TABLE', $ddl);
                $ddl = preg_replace('/^\s*CONSTRAINT .*\n/m', '', $ddl);
                $ddl = preg_replace('/,\s*\n\)/', "\n)", $ddl);
                DB::statement($ddl);
                $temporary[] = $table;
            }
            $seeder->seedForCompany($companyId, true);
            $this->info('Mock validado no schema real, em tabelas temporárias.');
        } finally {
            foreach (array_reverse($temporary) as $table) DB::statement('DROP TEMPORARY TABLE `'.$table.'`');
        }
    }
}
