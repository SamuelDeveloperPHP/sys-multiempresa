<?php

namespace App\Services\Frota;

use App\Models\Frota\Modelo3D;
use App\Models\Frota\Modelo3DPeca;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Guarda arquivos GLB da biblioteca de modelos 3D e cadastra o nome de cada peça.
 *
 * Os arquivos ficam no disco local (privado):
 * - modelo padrão:          frota/3d/padrao/{uuid}.glb
 * - modelo próprio empresa: empresas/{company_id}/frota/3d/{uuid}.glb
 * e só são entregues pela rota que confere a empresa.
 *
 * Modelo protegido (comprado, a licença proíbe entregar o arquivo aberto): vai para o
 * disco cifrado em AES-256-GCM, com extensão .sm3d e uma chave só dele. Formato:
 * "SM3D" + versão (1 byte) + IV (12) + conteúdo cifrado + etiqueta (16).
 * Quem abre é resources/js/Components/Frota/arquivo3d.js.
 */
class BibliotecaModelos3D
{
    public const DISCO = 'local';
    public const TAMANHO_MAXIMO = 60 * 1024 * 1024;
    public const CABECALHO_PROTEGIDO = "SM3D\x01";

    /** @param int|null $companyId null = modelo padrão (só o Master ou o comando de importação) */
    public function guardar(string $conteudo, string $nome, ?int $companyId, ?string $descricao = null, ?string $usuario = null, array $rotulos = [], bool $protegido = false): Modelo3D
    {
        $malhas = $this->nomesDasMalhas($conteudo);
        $pasta = $companyId ? "empresas/{$companyId}/frota/3d" : 'frota/3d/padrao';
        $caminho = $pasta.'/'.Str::uuid().($protegido ? '.sm3d' : '.glb');
        $chave = $protegido ? random_bytes(32) : null;
        $gravado = $chave ? $this->cifrar($conteudo, $chave) : $conteudo;

        if (! Storage::disk(self::DISCO)->put($caminho, $gravado)) {
            throw new \RuntimeException('Não foi possível salvar o arquivo do modelo 3D.');
        }

        try {
            return DB::transaction(function () use ($conteudo, $nome, $companyId, $descricao, $usuario, $rotulos, $malhas, $caminho, $chave, $gravado) {
                $modelo = Modelo3D::withoutGlobalScopes()->create([
                    'company_id'    => $companyId,
                    'nome'          => $nome,
                    'descricao'     => $descricao,
                    'arquivo'       => $caminho,
                    'tamanho_bytes' => strlen($gravado),
                    'hash'          => hash('sha256', $conteudo), // do GLB original, para achar repetidos
                    'chave'         => $chave ? base64_encode($chave) : null,
                    'ativo'         => true,
                    'user_create'   => $usuario,
                ]);

                foreach ($malhas as $parte) {
                    Modelo3DPeca::withoutGlobalScopes()->create([
                        'modelo_3d_id' => $modelo->id,
                        'company_id'   => $companyId,
                        'parte_nome'   => $parte,
                        'rotulo'       => $rotulos[$parte] ?? $this->rotuloPadrao($parte),
                        'user_create'  => $usuario,
                    ]);
                }

                return $modelo;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISCO)->delete($caminho);
            throw $e;
        }
    }

    /**
     * Lê o JSON de dentro do GLB e devolve o nome de cada objeto que tem malha
     * (é o nome que o visualizador recebe quando o usuário toca uma peça).
     *
     * @return list<string>
     */
    public function nomesDasMalhas(string $conteudo): array
    {
        if (strlen($conteudo) > self::TAMANHO_MAXIMO) {
            throw new InvalidArgumentException('O arquivo passa de 60 MB.');
        }
        if (strlen($conteudo) < 20 || substr($conteudo, 0, 4) !== 'glTF') {
            throw new InvalidArgumentException('O arquivo não é um modelo GLB (glTF binário).');
        }

        ['tamanho' => $tamanhoJson, 'tipo' => $tipo] = unpack('Vtamanho/Vtipo', substr($conteudo, 12, 8));
        if ($tipo !== 0x4E4F534A || $tamanhoJson <= 0 || 20 + $tamanhoJson > strlen($conteudo)) {
            throw new InvalidArgumentException('O GLB não tem o bloco de descrição (JSON) esperado.');
        }

        $gltf = json_decode(substr($conteudo, 20, $tamanhoJson), true);
        if (! is_array($gltf)) {
            throw new InvalidArgumentException('A descrição (JSON) do GLB está corrompida.');
        }

        $nomes = [];
        foreach ($gltf['nodes'] ?? [] as $i => $node) {
            if (! isset($node['mesh'])) {
                continue;
            }
            $nome = trim((string) ($node['name'] ?? $gltf['meshes'][$node['mesh']]['name'] ?? ''));
            $nomes[] = $nome !== '' ? $nome : "peca_{$i}";
        }

        return array_values(array_unique($nomes));
    }

    private function cifrar(string $conteudo, string $chave): string
    {
        $iv = random_bytes(12);
        $cifrado = openssl_encrypt($conteudo, 'aes-256-gcm', $chave, OPENSSL_RAW_DATA, $iv, $etiqueta);
        if ($cifrado === false) {
            throw new \RuntimeException('Não foi possível proteger o arquivo do modelo 3D.');
        }

        return self::CABECALHO_PROTEGIDO.$iv.$cifrado.$etiqueta;
    }

    /** "Para-choque_dianteiro" → "Para-choque dianteiro" */
    public function rotuloPadrao(string $parte): string
    {
        $rotulo = trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', $parte)));

        return Str::ucfirst($rotulo !== '' ? $rotulo : $parte);
    }

    public function excluirArquivo(Modelo3D $modelo): void
    {
        Storage::disk(self::DISCO)->delete($modelo->arquivo);
    }
}
