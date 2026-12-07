<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

class Romaneio extends Model
{
    use Tenantable;
    protected $table = 'romaneios';
    protected $guarded = ['id'];
    protected $attributes = ['status' => 'rascunho', 'lock_version' => 1, 'current_version' => 0];
    protected $casts = ['rascunho' => 'array', 'lock_version' => 'integer', 'current_version' => 'integer'];
    public function versoes() { return $this->hasMany(RomaneioVersao::class, 'romaneio_id')->orderByDesc('version'); }
    public function movimentacao() { return $this->belongsTo(VeiculoLocacao::class, 'movimentacao_id')->withTrashed(); }
    public function eventos() { return $this->hasMany(RomaneioEvento::class, 'romaneio_id')->orderByDesc('id'); }
}
