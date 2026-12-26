<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Onde as cópias ficam (pasta do servidor ou serviço externo):
 *
 *   copias/AAAA-MM-DD_HHMMSS/  banco.sql.gz, arquivos.json.gz e resumo.json
 *   objetos/ab/abcd...         conteúdo dos arquivos, guardado uma vez só
 *
 * O resumo é gravado por último: cópia sem resumo não terminou e não conta.
 */
class RepositorioBackup
{
    public const PADRAO_ID = '/^\d{4}-\d{2}-\d{2}_\d{6}$/';

    public function __construct(private readonly Filesystem $disco, public readonly string $nome)
    {
    }

    public static function local(): self
    {
        $pasta = (string) config('backup.pasta');
        if (! is_dir($pasta) && ! @mkdir($pasta, 0750, true) && ! is_dir($pasta)) {
            throw new BackupException('Não foi possível criar a pasta do backup (BACKUP_PASTA).');
        }

        return new self(Storage::build(['driver' => 'local', 'root' => $pasta, 'throw' => true, 'links' => 'skip',
            'permissions' => ['file' => ['private' => 0600], 'dir' => ['private' => 0700]], 'visibility' => 'private',
            'directory_visibility' => 'private']), 'local');
    }

    public static function externo(): ?self
    {
        $disco = config('backup.externo.disco');

        return $disco ? new self(Storage::disk($disco), 'externo') : null;
    }

    /** A identificação usa o relógio do sistema (UTC); para as pessoas, mostra o horário de Brasília. */
    public static function dataLegivel(string $id): string
    {
        return Carbon::createFromFormat('Y-m-d_His', $id)->timezone('America/Sao_Paulo')->format('d/m/Y H:i');
    }

    /** @return array<string, array> resumos das cópias completas, da mais nova para a mais antiga */
    public function copias(): array
    {
        $copias = [];
        foreach ($this->ids() as $id) {
            if ($this->disco->exists("copias/{$id}/resumo.json")) {
                $resumo = json_decode((string) $this->disco->get("copias/{$id}/resumo.json"), true);
                if (is_array($resumo)) {
                    $copias[$id] = $resumo;
                }
            }
        }

        return $copias;
    }

    /** @return array<string, int> objeto => tamanho gravado */
    public function objetos(): array
    {
        $objetos = [];
        foreach ($this->disco->getDriver()->listContents('objetos', true) as $item) {
            if ($item->isFile()) {
                $objetos[basename($item->path())] = (int) $item->fileSize();
            }
        }

        return $objetos;
    }

    public static function caminhoObjeto(string $hash): string
    {
        return 'objetos/'.substr($hash, 0, 2).'/'.$hash;
    }

    public function enviar(string $origemLocal, string $caminho): void
    {
        $recurso = @fopen($origemLocal, 'rb');
        if ($recurso === false) {
            throw new BackupException('Não foi possível ler um arquivo temporário do backup.');
        }
        try {
            $this->disco->writeStream($caminho, $recurso);
        } finally {
            if (is_resource($recurso)) {
                fclose($recurso);
            }
        }
        clearstatcache();
        if ($this->disco->size($caminho) !== filesize($origemLocal)) {
            throw new BackupException('A cópia gravada ficou com tamanho diferente do original.');
        }
    }

    public function escrever(string $caminho, string $conteudo): void
    {
        $this->disco->put($caminho, $conteudo);
    }

    public function baixar(string $caminho, string $destinoLocal): void
    {
        if (! $this->disco->exists($caminho)) {
            throw new BackupException("Falta um arquivo da cópia: {$caminho}");
        }
        $entrada = $this->disco->readStream($caminho);
        $saida = @fopen($destinoLocal, 'wb');
        if (! $entrada || ! $saida || stream_copy_to_stream($entrada, $saida) === false) {
            throw new BackupException('Não foi possível ler um arquivo da cópia.');
        }
        fclose($entrada);
        fclose($saida);
    }

    /** Apaga a cópia. O resumo sai primeiro, para ela deixar de contar mesmo se parar no meio. */
    public function excluirCopia(string $id): void
    {
        if (! preg_match(self::PADRAO_ID, $id)) {
            throw new BackupException('Identificação de cópia inválida.');
        }
        $this->disco->delete("copias/{$id}/resumo.json");
        $this->disco->deleteDirectory("copias/{$id}");
    }

    public function excluirObjeto(string $hash): void
    {
        $this->disco->delete(self::caminhoObjeto($hash));
    }

    /** @return list<string> cópias que não terminaram há mais de dois dias */
    public function abandonadas(): array
    {
        $limite = Carbon::now()->subDays(2)->format('Y-m-d_His');

        return array_values(array_filter($this->ids(),
            fn ($id) => $id < $limite && ! $this->disco->exists("copias/{$id}/resumo.json")));
    }

    /** @return list<string> da mais nova para a mais antiga */
    private function ids(): array
    {
        $ids = array_filter(array_map('basename', $this->disco->directories('copias')), fn ($id) => preg_match(self::PADRAO_ID, $id));
        rsort($ids);

        return array_values($ids);
    }
}
