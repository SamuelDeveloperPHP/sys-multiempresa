<?php

namespace App\Services\Frota\Defeitos;

use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoFoto;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fotos do defeito. A tela e o app já mandam a imagem reduzida; aqui ela é conferida e guardada. */
class FotosDefeito
{
    public const DISCO = 'local';
    public const MAXIMO = 12;          // por defeito
    public const MAX_BYTES = 3145728;  // 3 MB, já decodificada

    private const FORMATOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function guardar(Defeito $defeito, string $conteudo, string $momento = 'defeito', ?string $uuid = null): DefeitoFoto
    {
        $mime = $this->conferir($conteudo);
        $hash = hash('sha256', $conteudo);
        $arquivo = "empresas/{$defeito->company_id}/frota/defeitos/{$defeito->id}/".Str::uuid().'.'.self::FORMATOS[$mime];

        try {
            return DB::transaction(function () use ($defeito, $conteudo, $momento, $uuid, $hash, $arquivo) {
                // O bloqueio vale para o limite e para a mesma foto enviada duas vezes ao mesmo tempo.
                Defeito::query()->lockForUpdate()->findOrFail($defeito->id);
                $fotos = DefeitoFoto::query()->where('defeito_id', $defeito->id)->get();
                if ($igual = $fotos->first(fn (DefeitoFoto $f) => $f->hash === $hash || ($uuid && $f->client_uuid === $uuid))) {
                    return $igual;
                }
                if ($fotos->count() >= self::MAXIMO) {
                    throw new DomainException('Este defeito já tem '.self::MAXIMO.' fotos. Remova uma para incluir outra.');
                }
                if (! Storage::disk(self::DISCO)->put($arquivo, $conteudo)) {
                    throw new \RuntimeException('Falha ao guardar a foto do defeito.');
                }

                return DefeitoFoto::create(['company_id' => $defeito->company_id, 'defeito_id' => $defeito->id, 'user_id' => Auth::id(), 'ator' => Auth::user()?->name,
                    'momento' => $momento, 'arquivo' => $arquivo, 'tamanho_bytes' => strlen($conteudo), 'hash' => $hash, 'client_uuid' => $uuid]);
            }, 3);
        } catch (\Throwable $e) {
            Storage::disk(self::DISCO)->delete($arquivo);
            throw $e;
        }
    }

    /** Apaga de verdade: a foto pode mostrar uma pessoa ou um documento por engano. O histórico guarda quem removeu. */
    public function remover(Defeito $defeito, DefeitoFoto $foto, TratamentoDefeitos $tratamento): void
    {
        $arquivo = $foto->arquivo;
        DB::transaction(function () use ($defeito, $foto, $tratamento) {
            $foto->delete();
            $tratamento->registrarFoto($defeito, $foto->momento, removida: true);
        });
        Storage::disk(self::DISCO)->delete($arquivo);
    }

    public function servir(DefeitoFoto $foto): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISCO)->exists($foto->arquivo), 404);

        return Storage::disk(self::DISCO)->response($foto->arquivo, "defeito-{$foto->defeito_id}-{$foto->id}.".pathinfo($foto->arquivo, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function conferir(string $conteudo): string
    {
        if (strlen($conteudo) > self::MAX_BYTES) {
            throw new DomainException('A foto passa de 3 MB. Envie uma menor.');
        }
        $imagem = $conteudo !== '' ? @getimagesizefromstring($conteudo) : false;
        if (! $imagem || ! isset(self::FORMATOS[$imagem['mime']]) || $imagem[0] * $imagem[1] > 50000000) {
            throw new DomainException('O arquivo não é uma foto JPEG, PNG ou WebP válida.');
        }

        return $imagem['mime'];
    }
}
