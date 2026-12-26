<?php

namespace App\Console\Commands;

use App\Models\Frota\Modelo3D;
use App\Services\Frota\BibliotecaModelos3D;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Importa um arquivo GLB para a biblioteca de modelos 3D.
 *
 * Exemplos:
 *   php artisan frota:importar-modelo-3d "C:\...\delivery9.80_leve.glb" --nome="Delivery 9.80"
 *   php artisan frota:importar-modelo-3d arquivo.glb --nome="Escavadeira" --nomes=nomes.json
 *   php artisan frota:importar-modelo-3d arquivo.glb --nome="Caminhão da empresa" --empresa=3
 *
 * Sem --empresa o modelo vai para a biblioteca padrão (todas as empresas veem).
 * --nomes aceita um JSON {"nome_da_malha": "Nome que aparece"}.
 * --protegido é para modelo comprado: o arquivo fica cifrado no disco e no envio.
 */
class ImportarModelo3D extends Command
{
    protected $signature = 'frota:importar-modelo-3d
        {arquivo : caminho do arquivo .glb}
        {--nome= : nome do modelo (padrão: nome do arquivo)}
        {--descricao= : descrição}
        {--nomes= : JSON com o nome de cada peça}
        {--empresa= : id da empresa, para um modelo próprio dela}
        {--protegido : modelo comprado, guarda e envia o arquivo cifrado}';

    protected $description = 'Importa um GLB para a biblioteca de modelos 3D do módulo Defeitos 3D';

    public function handle(BibliotecaModelos3D $biblioteca): int
    {
        $arquivo = (string) $this->argument('arquivo');
        if (! is_file($arquivo)) {
            $this->error("Arquivo não encontrado: {$arquivo}");

            return self::FAILURE;
        }

        $rotulos = [];
        if ($json = $this->option('nomes')) {
            $rotulos = is_file($json) ? json_decode((string) file_get_contents($json), true) : null;
            if (! is_array($rotulos)) {
                $this->error("JSON de nomes inválido: {$json}");

                return self::FAILURE;
            }
        }

        $empresa = $this->option('empresa') !== null ? (int) $this->option('empresa') : null;
        $nome = $this->option('nome') ?: pathinfo($arquivo, PATHINFO_FILENAME);
        $conteudo = (string) file_get_contents($arquivo);

        $repetido = Modelo3D::withoutGlobalScopes()->where('hash', hash('sha256', $conteudo))
            ->where('company_id', $empresa)->whereNull('deleted_at')->first();
        if ($repetido && $this->option('protegido') && ! $repetido->ehProtegido()) {
            $this->error("Este arquivo já está na biblioteca SEM proteção como \"{$repetido->nome}\" (id {$repetido->id}). Exclua esse modelo antes de importar o protegido.");

            return self::FAILURE;
        }
        if ($repetido) {
            $this->warn("Este arquivo já está na biblioteca como \"{$repetido->nome}\" (id {$repetido->id}). Nada foi importado.");

            return self::SUCCESS;
        }

        try {
            $modelo = $biblioteca->guardar($conteudo, $nome, $empresa, $this->option('descricao'), 'importacao', $rotulos, (bool) $this->option('protegido'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $pecas = $modelo->pecas()->withoutGlobalScopes()->count();
        $onde = $empresa ? "empresa {$empresa}" : 'biblioteca padrão';
        $this->info("Importado \"{$modelo->nome}\" (id {$modelo->id}) na {$onde}: {$pecas} peças, ".round($modelo->tamanho_bytes / 1048576, 1).' MB.'.($modelo->ehProtegido() ? ' Arquivo protegido.' : ''));

        return self::SUCCESS;
    }
}
