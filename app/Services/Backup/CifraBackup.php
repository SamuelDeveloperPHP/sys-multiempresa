<?php

namespace App\Services\Backup;

/**
 * Cifra os arquivos da cópia em blocos (XChaCha20-Poly1305), sem carregar tudo na memória.
 * Arquivo cortado ou alterado não abre. Formato: "SMBK" + versão + cabeçalho (24) + blocos.
 *
 * Sem chave, os arquivos passam sem cifra e o nome do conteúdo é um SHA-256 comum.
 */
class CifraBackup
{
    private const MARCA = "SMBK\x01";
    private const BLOCO = 65536;

    private function __construct(private readonly ?string $chave)
    {
    }

    public static function daConfiguracao(): self
    {
        $texto = (string) config('backup.chave');
        if ($texto === '') {
            return new self(null);
        }
        if (! function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push')) {
            throw new BackupException('O PHP do servidor está sem a extensão "sodium", necessária para cifrar o backup.');
        }
        $chave = base64_decode($texto, true);
        if ($chave === false || strlen($chave) !== 32) {
            throw new BackupException('BACKUP_CHAVE inválida. Gere uma com "php artisan backup:gerar-chave".');
        }

        return new self($chave);
    }

    public function ativa(): bool
    {
        return $this->chave !== null;
    }

    /** Identifica a chave sem revelar nada dela. */
    public function impressao(): ?string
    {
        return $this->chave ? substr(hash_hmac('sha256', 'impressao-da-chave', $this->chave), 0, 16) : null;
    }

    /** Contador do nome do conteúdo; com chave, o nome não revela o hash do arquivo. */
    public function iniciarHash(): \HashContext
    {
        return $this->chave ? hash_init('sha256', HASH_HMAC, $this->chave) : hash_init('sha256');
    }

    /**
     * Copia a entrada para a saída, cifrando quando há chave.
     *
     * @return array{hash: string, bytes: int} do conteúdo original
     */
    public function gravar(string $origem, string $destino): array
    {
        $entrada = $this->abrir($origem, 'rb');
        $saida = $this->abrir($destino, 'wb');
        try {
            $hash = $this->iniciarHash();
            $bytes = 0;
            $estado = null;
            if ($this->chave) {
                [$estado, $cabecalho] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->chave);
                $this->escrever($saida, self::MARCA.$cabecalho);
            }
            $bloco = $this->ler($entrada, self::BLOCO);
            do {
                $proximo = $bloco === '' ? '' : $this->ler($entrada, self::BLOCO);
                hash_update($hash, $bloco);
                $bytes += strlen($bloco);
                $this->escrever($saida, $estado === null ? $bloco : sodium_crypto_secretstream_xchacha20poly1305_push(
                    $estado, $bloco, '', $proximo === ''
                        ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                        : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE
                ));
                $bloco = $proximo;
            } while ($bloco !== '');

            return ['hash' => hash_final($hash), 'bytes' => $bytes];
        } finally {
            fclose($entrada);
            fclose($saida);
        }
    }

    /**
     * Abre um arquivo da cópia. Sem destino, só confere.
     *
     * @return array{hash: string, bytes: int} do conteúdo original
     */
    public function abrirPara(string $origem, ?string $destino): array
    {
        $entrada = $this->abrir($origem, 'rb');
        $saida = $destino === null ? null : $this->abrir($destino, 'wb');
        try {
            $hash = $this->iniciarHash();
            $bytes = 0;
            $entregar = function (string $bloco) use ($hash, &$bytes, $saida) {
                hash_update($hash, $bloco);
                $bytes += strlen($bloco);
                if ($saida) {
                    $this->escrever($saida, $bloco);
                }
            };

            if (! $this->chave) {
                while (($bloco = $this->ler($entrada, self::BLOCO)) !== '') {
                    $entregar($bloco);
                }

                return ['hash' => hash_final($hash), 'bytes' => $bytes];
            }

            $marca = $this->ler($entrada, strlen(self::MARCA));
            $cabecalho = $this->ler($entrada, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if ($marca !== self::MARCA || strlen($cabecalho) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
                throw new BackupException('Arquivo da cópia corrompido ou sem cifra.');
            }
            $estado = sodium_crypto_secretstream_xchacha20poly1305_init_pull($cabecalho, $this->chave);
            $fim = false;
            while (($bloco = $this->ler($entrada, self::BLOCO + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)) !== '') {
                $aberto = $fim ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($estado, $bloco);
                if ($aberto === false) {
                    throw new BackupException('Arquivo da cópia corrompido ou cifrado com outra chave.');
                }
                $entregar($aberto[0]);
                $fim = $aberto[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
            }
            if (! $fim) {
                throw new BackupException('Arquivo da cópia incompleto.');
            }

            return ['hash' => hash_final($hash), 'bytes' => $bytes];
        } finally {
            fclose($entrada);
            if ($saida) {
                fclose($saida);
            }
        }
    }

    /** @return resource */
    private function abrir(string $caminho, string $modo)
    {
        $recurso = @fopen($caminho, $modo);
        if ($recurso === false) {
            throw new BackupException(($modo === 'rb' ? 'Não foi possível ler: ' : 'Não foi possível gravar: ').$caminho);
        }

        return $recurso;
    }

    /** @param resource $recurso */
    private function ler($recurso, int $bytes): string
    {
        $lido = stream_get_contents($recurso, $bytes);
        if ($lido === false) {
            throw new BackupException('Falha de leitura durante o backup.');
        }

        return $lido;
    }

    /** @param resource $recurso */
    private function escrever($recurso, string $dados): void
    {
        if ($dados !== '' && @fwrite($recurso, $dados) !== strlen($dados)) {
            throw new BackupException('Falha de gravação durante o backup. Confira o espaço em disco.');
        }
    }
}
