<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class PneuPolitica extends Model
{
    use Tenantable;

    protected $table = 'pneu_politicas';

    protected $fillable = [
        'company_id', 'sulco_minimo', 'sulco_alerta', 'inspecao_dias', 'dot_anos', 'dot_aviso_meses', 'vidas_max', 'emails', 'user_edit',
    ];

    protected $casts = [
        'sulco_minimo' => 'float', 'sulco_alerta' => 'float', 'inspecao_dias' => 'integer', 'dot_anos' => 'integer',
        'dot_aviso_meses' => 'integer', 'vidas_max' => 'integer', 'emails' => 'array',
    ];
}
