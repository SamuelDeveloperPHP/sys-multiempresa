<?php

namespace App\Console\Commands;

use App\Models\Company;
use Database\Seeders\FrotaDemonstracaoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PopularFrotaDemo extends Command
{
    protected $signature = 'demo:popular-frota {--company= : Empresa das filiais demonstrativas} {--execute : Grava o cenário sem apagar registros}';

    protected $description = 'Adiciona sete veículos fictícios e seus históricos completos à demonstração local';

    public function handle(FrotaDemonstracaoSeeder $seeder): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Disponível somente em ambiente local/teste.');

            return self::FAILURE;
        }
        $company = filter_var($this->option('company'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $company || ! Company::find($company)) {
            $this->error('Informe uma empresa existente.');

            return self::INVALID;
        }
        if (DB::getDriverName() === 'mysql' && (DB::connection()->getDatabaseName() !== 'sys_engeativos' || ! in_array(DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost']))) {
            $this->error('O mock exige o banco local sys_engeativos.');

            return self::FAILURE;
        }
        $this->info('Sete veículos; três locações, corretivas, preventivas, leituras, diários, abastecimentos, checklists e depreciações por veículo; pneus montados e reservas; documentos e seguros.');
        if (! $this->option('execute')) {
            $this->info('Simulação: nenhum registro alterado. Use --execute para gravar.');

            return self::SUCCESS;
        }
        // Backup privado do estado operacional anterior; não inclui credenciais de usuários.
        $tables = Schema::getTableListing(DB::getDriverName() === 'mysql' ? DB::connection()->getDatabaseName() : null, false);
        $backup = [];
        foreach ($tables as $table) {
            if (preg_match('/^(veiculo|pneu|estoque_|fornecedores$|marca_maquinas$|modelo_maquinas$|tipos_veiculos$|combustiveis$)/', $table)) {
                $backup[$table] = DB::table($table)->get()->toArray();
            }
        }
        $path = 'demo-backups/frota-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json.gz';
        $contents = gzencode(json_encode(['company_id' => $company, 'tables' => $backup], JSON_THROW_ON_ERROR), 6);
        if (! Storage::disk('local')->put($path, $contents) || Storage::disk('local')->get($path) !== $contents) {
            throw new \RuntimeException('Backup não pôde ser verificado; nenhum mock será criado.');
        }
        $result = $seeder->seedForCompany($company);
        $this->info(json_encode($result, JSON_UNESCAPED_UNICODE).' — backup privado: '.$path);

        return self::SUCCESS;
    }
}
