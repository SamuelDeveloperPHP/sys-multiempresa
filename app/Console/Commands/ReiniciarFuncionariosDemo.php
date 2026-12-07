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

class ReiniciarFuncionariosDemo extends Command
{
    protected $signature = 'demo:reiniciar-funcionarios {--company= : Empresa que receberá o mock} {--execute : Limpa globalmente os cadastros de funcionários e documentos após backup privado}';
    protected $description = 'Prepara 21 funcionários fictícios, com IDs 1–21 e sete por filial; disponível somente em ambiente local/teste';

    private const CLEAR = [
        'anexos_funcionarios_historico', 'anexos_funcionarios', 'funcionarios_qualificacoes',
        'funcionarios_funcao_qualificacoes', 'funcionarios_docs', 'funcionario_funcao_epi_justificar',
        'funcionarios_obs_cargos_salarios', 'funcionarios_transferencia', 'funcionarios_motivo_afastamento',
        'estoque_epi_fichas', 'user_funcionario', 'funcionarios',
    ];

    public function handle(FuncionariosDemonstracaoSeeder $seeder): int
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->error('Operação permitida somente em ambiente local ou de teste.');
            return self::FAILURE;
        }
        $companyId = filter_var($this->option('company'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$companyId || !Company::find($companyId)) {
            $this->error('Informe uma empresa existente em --company.');
            return self::INVALID;
        }
        $mysql = DB::getDriverName() === 'mysql';
        $tables = $mysql
            ? array_map(fn($row) => array_values((array)$row)[0], DB::select('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()'))
            : Schema::getTableListing(null, false);
        $clear = array_values(array_intersect(self::CLEAR, $tables));
        $references = [];
        $credentials = [];
        // Descobre também referências legadas sem FK para não reutilizar IDs com vínculo antigo.
        foreach ($tables as $table) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) throw new RuntimeException('Tabela inesperada.');
            $columns = Schema::getColumns($table);
            $names = array_column($columns, 'name');
            if (in_array('authenticatable_type', $names) && in_array('authenticatable_id', $names)) $credentials[] = $table;
            if (in_array($table, $clear)) continue;
            $foreignColumns = [];
            foreach (Schema::getForeignKeys($table) as $fk) {
                if ($fk['foreign_table'] === 'funcionarios') $foreignColumns = array_merge($foreignColumns, $fk['columns']);
                elseif (in_array($fk['foreign_table'], $clear)) throw new RuntimeException('Dependência adicional requer tratamento: '.$table);
            }
            foreach ($columns as $column) {
                if (in_array($column['name'], $foreignColumns) || preg_match('/^(id_funcionario(_destino)?|funcionario_id|retirante_funcionario_id|id_motorista)$/', $column['name'])) {
                    if (!$column['nullable']) throw new RuntimeException('Vínculo obrigatório exige tratamento: '.$table.'.'.$column['name']);
                    $references[$table][] = $column['name'];
                }
            }
        }
        $this->info('Banco: '.DB::connection()->getDatabaseName().'. Reinicialização GLOBAL de funcionários/anexos/documentos; mock na empresa '.$companyId.'.');
        $this->table(['Tabela a limpar', 'Registros'], array_map(fn($table) => [$table, DB::table($table)->count()], $clear));
        if (!$this->option('execute')) {
            $this->info('Simulação concluída. Nenhuma alteração realizada.');
            return self::SUCCESS;
        }
        $backupPath = 'demo-backups/funcionarios-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json.gz';
        $backup = ['database' => DB::connection()->getDatabaseName(), 'company_id' => $companyId, 'created_at' => now()->toIso8601String(), 'tables' => []];
        foreach (array_unique(array_merge($clear, array_keys($references), $credentials, ['obras', 'obra_user', 'funcao_funcionarios', 'funcionarios_setor'])) as $table) {
            if (in_array($table, $tables)) $backup['tables'][$table] = DB::table($table)->get()->all();
        }
        $binary = gzencode(json_encode($backup, JSON_THROW_ON_ERROR), 6);
        if (!Storage::disk('local')->put($backupPath, $binary)) throw new RuntimeException('Não foi possível salvar o backup.');
        $restored = json_decode(gzdecode(Storage::disk('local')->get($backupPath)), true, 512, JSON_THROW_ON_ERROR);
        if (count($restored['tables']['funcionarios']) !== DB::table('funcionarios')->count()) throw new RuntimeException('Verificação do backup falhou.');
        $this->info('Backup privado: '.Storage::disk('local')->path($backupPath));
        DB::transaction(function () use ($clear, $references, $credentials, $seeder, $companyId) {
            foreach ($references as $table => $columns) foreach ($columns as $column) DB::table($table)->whereNotNull($column)->update([$column => null]);
            foreach ($credentials as $table) DB::table($table)->whereIn('authenticatable_type', [Funcionario::class, (new Funcionario)->getMorphClass()])->delete();
            foreach ($clear as $table) DB::table($table)->delete();
            $branches = $seeder->seedForCompany($companyId);
            $counts = DB::table('funcionarios')->selectRaw('id_obra, COUNT(*) as total')->groupBy('id_obra')->pluck('total')->all();
            if ($counts !== [7, 7, 7]) throw new RuntimeException('Distribuição dos funcionários inválida.');
        });
        // MySQL faz commit implícito de ALTER: só ajusta sequências depois da transação dos dados.
        if ($mysql) foreach ($clear as $table) {
            if (collect(Schema::getColumns($table))->contains(fn($column) => $column['auto_increment'])) {
                $next = ((int) DB::table($table)->max('id')) + 1;
                DB::statement('ALTER TABLE `'.$table.'` AUTO_INCREMENT = '.$next);
            }
        }
        $this->info('Concluído: Funcionário 1 a 21, IDs 1–21, sete em cada Filial 1–3. Anexos e documentos vazios.');
        return self::SUCCESS;
    }
}
