<?php

namespace App\Models\Frota;

use App\Helpers\CompanyContext;
use App\Models\Traits\TenantableComPadrao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Arquivo GLB que representa um modelo de veículo ou máquina no módulo Defeitos 3D.
 * company_id vazio = biblioteca padrão; preenchido = modelo próprio da empresa.
 */
class Modelo3D extends Model
{
    use SoftDeletes, TenantableComPadrao;

    protected $table = 'frota_modelos_3d';

    protected $fillable = [
        'company_id', 'nome', 'descricao', 'arquivo', 'tamanho_bytes', 'hash', 'chave', 'ativo',
        'user_create', 'user_edit',
    ];

    protected $casts = [
        'company_id'    => 'integer',
        'tamanho_bytes' => 'integer',
        'ativo'         => 'boolean',
        'chave'         => 'encrypted',
    ];

    protected $hidden = ['arquivo', 'chave'];

    public function pecas()
    {
        return $this->hasMany(Modelo3DPeca::class, 'modelo_3d_id');
    }

    public function veiculos()
    {
        return $this->hasMany(Veiculo::class, 'modelo_3d_id');
    }

    /** Endereço do arquivo; o ?v= muda quando o arquivo muda, para o navegador não usar cópia velha. */
    public function urlArquivo(): string
    {
        return route('admin.frota.defeitos-3d.modelos.arquivo', ['modelo3d' => $this->id, 'v' => substr((string) $this->hash, 0, 12)]);
    }

    /** Modelo comprado: o arquivo fica cifrado e só abre com a chave dele. */
    public function ehProtegido(): bool
    {
        return ($this->getAttributes()['chave'] ?? null) !== null;
    }

    /** Endereço da chave do arquivo; null nos modelos comuns. */
    public function urlChave(): ?string
    {
        return $this->ehProtegido() ? route('admin.frota.defeitos-3d.modelos.chave', ['modelo3d' => $this->id]) : null;
    }

    /**
     * Nome de cada peça: o padrão, trocado pelo nome próprio da empresa quando existe.
     *
     * @return array<string, array{rotulo: string, componente: ?string, proprio: bool}>
     */
    public function nomesDasPecas(): array
    {
        // Só os nomes da empresa atual: o Master sem empresa selecionada vê o padrão,
        // e não uma mistura dos nomes de todas as empresas.
        $empresa = CompanyContext::id();
        $pecas = $this->pecas()
            ->where(fn ($q) => $q->whereNull('company_id')->when($empresa, fn ($q) => $q->orWhere('company_id', $empresa)))
            ->orderByRaw('company_id is not null')
            ->get();

        $nomes = [];
        foreach ($pecas as $peca) {
            $nomes[$peca->parte_nome] = [
                'rotulo'     => $peca->rotulo,
                'componente' => $peca->componente,
                'proprio'    => $peca->company_id !== null,
            ];
        }

        return $nomes;
    }
}
