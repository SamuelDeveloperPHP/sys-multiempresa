<?php

namespace App\Console\Commands;

use App\Models\Frota\Combustivel;
use Database\Seeders\CombustivelSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrepararEmissoesFrota extends Command
{
    protected $signature = 'frota:preparar-emissoes {--execute : Inclui referências e corrige somente o combustível fictício sem fatores}';

    protected $description = 'Prepara fatores de referência de CO₂ sem sobrescrever cadastros personalizados';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Disponível somente em ambiente local/teste.');

            return self::FAILURE;
        }
        if (DB::getDriverName() === 'mysql' && (DB::connection()->getDatabaseName() !== 'sys_engeativos' || ! in_array(DB::connection()->getConfig('host'), ['127.0.0.1', 'localhost']))) {
            $this->error('Banco local inesperado.');

            return self::FAILURE;
        }
        if (! $this->option('execute')) {
            $this->info('Simulação: adiciona combustíveis de referência; mantém cadastros manuais.');

            return self::SUCCESS;
        }
        $path = 'demo-backups/emissoes-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json.gz';
        $backup = gzencode(json_encode(['combustiveis' => DB::table('combustiveis')->get(), 'abastecimentos' => DB::table('veiculo_abastecimentos')->get()], JSON_THROW_ON_ERROR), 6);
        if (! Storage::disk('local')->put($path, $backup) || Storage::disk('local')->get($path) !== $backup) {
            throw new \RuntimeException('Falha ao verificar backup.');
        }
        DB::transaction(function () {
            app(CombustivelSeeder::class)->run();
            $ref = Combustivel::withTrashed()->where('nome', 'Diesel S10')->firstOrFail();
            // O mock anterior tinha fatores zerados; preserva o ID e os 21 vínculos.
            Combustivel::where('nome', 'Diesel demonstrativo')->where('fator_fossil', 0)->where('fator_biogenico', 0)->update($ref->only(['fator_fossil', 'fator_biogenico', 'perc_biogenico', 'perfil_emissao', 'fonte_fatores', 'referencia_fatores']));
        });
        $this->info('Referências preparadas. Backup privado: '.$path);

        return self::SUCCESS;
    }
}
