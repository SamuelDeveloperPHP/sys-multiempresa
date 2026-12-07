<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class RomaneioVersao extends Model
{
    use Tenantable;
    protected $table = 'romaneio_versoes';
    protected $guarded = ['id'];
    protected $casts = ['snapshot' => 'array', 'version' => 'integer'];
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Versões submetidas são imutáveis.'));
        static::deleting(fn () => throw new \LogicException('Versões submetidas não podem ser excluídas.'));
    }
    public function romaneio() { return $this->belongsTo(Romaneio::class); }
    public function recebimentos() { return $this->hasMany(RomaneioRecebimento::class, 'version_id'); }
}
