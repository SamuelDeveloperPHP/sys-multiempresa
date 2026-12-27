<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Model;

/** Prazos de cada empresa para resolver um defeito, por gravidade. Sem registro, vale config/frota_defeitos.php. */
class DefeitoPolitica extends Model
{
    use Tenantable;

    protected $table = 'frota_defeito_politicas';

    protected $fillable = ['company_id', 'horas_critica', 'horas_alta', 'horas_media', 'horas_baixa', 'user_edit'];

    /** @return array{critica: int, alta: int, media: int, baixa: int} horas por gravidade */
    public static function daEmpresa(int $empresa): array
    {
        $p = static::withoutGlobalScopes()->where('company_id', $empresa)->first();

        return collect(config('frota_defeitos.prazos'))->map(fn ($padrao, $g) => (int) ($p?->{"horas_{$g}"} ?? $padrao))->all();
    }
}
