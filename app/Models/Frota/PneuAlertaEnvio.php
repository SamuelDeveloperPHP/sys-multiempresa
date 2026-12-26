<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class PneuAlertaEnvio extends Model
{
    use Tenantable;

    protected $table = 'pneu_alerta_envios';

    protected $fillable = [
        'company_id', 'motivo', 'situacao', 'destinatarios', 'alertas', 'tentativas', 'erro', 'ultima_tentativa_em', 'enviado_em',
    ];

    protected $casts = [
        'destinatarios' => 'array', 'alertas' => 'array', 'tentativas' => 'integer', 'ultima_tentativa_em' => 'datetime', 'enviado_em' => 'datetime',
    ];
}
