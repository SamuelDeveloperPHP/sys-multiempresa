<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

/** Um e-mail de aviso de defeitos, com as tentativas e o resultado. */
class DefeitoEnvio extends Model
{
    use Tenantable;

    protected $table = 'frota_defeito_envios';

    protected $fillable = ['company_id', 'user_id', 'motivo', 'situacao', 'destinatarios', 'defeitos', 'tentativas', 'erro', 'ultima_tentativa_em', 'enviado_em'];

    protected $casts = ['destinatarios' => 'array', 'defeitos' => 'array', 'user_id' => 'integer', 'tentativas' => 'integer', 'ultima_tentativa_em' => 'datetime', 'enviado_em' => 'datetime'];
}
