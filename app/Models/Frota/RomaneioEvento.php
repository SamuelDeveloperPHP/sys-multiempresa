<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class RomaneioEvento extends Model
{
    use Tenantable;
    protected $table = 'romaneio_eventos';
    protected $guarded = ['id'];
    protected $casts = ['dados' => 'array'];
}
