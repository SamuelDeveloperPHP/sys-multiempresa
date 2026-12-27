<?php

namespace App\Models\Frota;

use App\Models\Scopes\FilialDoPneuScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

#[ScopedBy(FilialDoPneuScope::class)]
class PneuOperacaoItem extends Model
{
    public $timestamps = false;

    protected $table = 'pneu_operacao_itens';

    protected $fillable = ['operacao_id', 'pneu_id', 'antes', 'depois'];

    protected $casts = ['antes' => 'array', 'depois' => 'array'];

    public function pneu() { return $this->belongsTo(Pneu::class, 'pneu_id')->withTrashed(); }
}
