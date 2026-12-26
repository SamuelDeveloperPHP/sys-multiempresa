<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class PneuRegraMedida extends Model
{
    use Tenantable;

    protected $table = 'pneu_regras_medida';

    protected $fillable = [
        'company_id', 'medida', 'medida_chave', 'estoque_minimo', 'vidas_max', 'pressao_min', 'pressao_max',
        'pressao_dianteiro_min', 'pressao_dianteiro_max', 'user_edit',
    ];

    protected $casts = [
        'estoque_minimo' => 'integer', 'vidas_max' => 'integer', 'pressao_min' => 'integer', 'pressao_max' => 'integer',
        'pressao_dianteiro_min' => 'integer', 'pressao_dianteiro_max' => 'integer',
    ];
}
