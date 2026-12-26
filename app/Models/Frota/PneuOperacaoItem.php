<?php

namespace App\Models\Frota;

use Illuminate\Database\Eloquent\Model;

class PneuOperacaoItem extends Model
{
    public $timestamps = false;

    protected $table = 'pneu_operacao_itens';

    protected $fillable = ['operacao_id', 'pneu_id', 'antes', 'depois'];

    protected $casts = ['antes' => 'array', 'depois' => 'array'];

    public function pneu() { return $this->belongsTo(Pneu::class, 'pneu_id')->withTrashed(); }
}
