<?php

namespace App\Models\Frota;

use App\Models\Traits\TenantableComPadrao;
use Illuminate\Database\Eloquent\Model;

/**
 * Nome amigável de uma peça do GLB. company_id vazio = nome padrão;
 * preenchido = nome que só aquela empresa vê (substitui o padrão para ela).
 */
class Modelo3DPeca extends Model
{
    use TenantableComPadrao;

    protected $table = 'frota_modelo_3d_pecas';

    protected $fillable = [
        'modelo_3d_id', 'company_id', 'parte_nome', 'rotulo', 'componente',
        'user_create', 'user_edit',
    ];

    protected $casts = [
        'company_id' => 'integer',
    ];

    public function modelo()
    {
        return $this->belongsTo(Modelo3D::class, 'modelo_3d_id');
    }
}
