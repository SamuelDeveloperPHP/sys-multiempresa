<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

/** Uma linha do histórico do defeito. Só é criada; nunca muda. */
class DefeitoEvento extends Model
{
    use Tenantable;

    public const UPDATED_AT = null;

    protected $table = 'frota_defeito_eventos';

    protected $fillable = ['company_id', 'defeito_id', 'user_id', 'ator', 'tipo', 'de', 'para', 'texto', 'manutencao_id'];
}
