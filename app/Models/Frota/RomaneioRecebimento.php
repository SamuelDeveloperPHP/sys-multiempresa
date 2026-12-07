<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class RomaneioRecebimento extends Model
{
    use Tenantable;
    protected $table = 'romaneio_recebimentos';
    protected $guarded = ['id'];
    protected $casts = ['recebido_em' => 'datetime'];
}
