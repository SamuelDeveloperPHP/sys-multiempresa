<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class DefeitoFoto extends Model
{
    use Tenantable;

    public const UPDATED_AT = null;

    protected $table = 'frota_defeito_fotos';

    protected $fillable = ['company_id', 'defeito_id', 'user_id', 'ator', 'momento', 'arquivo', 'tamanho_bytes', 'hash', 'client_uuid'];

    protected $hidden = ['arquivo'];

    protected $casts = ['company_id' => 'integer', 'defeito_id' => 'integer', 'user_id' => 'integer'];

    public function defeito()
    {
        return $this->belongsTo(Defeito::class, 'defeito_id');
    }

    /** @return array{id: int, momento: string, url: string, ator: ?string, quando: ?string} */
    public function paraTela(bool $app = false): array
    {
        return [
            'id' => $this->id, 'momento' => $this->momento, 'ator' => $this->ator, 'quando' => $this->created_at?->toIso8601String(),
            'url' => $app ? "/api/mobile/defeitos-3d/fotos/{$this->id}" : route('admin.frota.defeitos-3d.fotos.show', [$this->defeito_id, $this->id], false),
        ];
    }
}
