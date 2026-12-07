<?php

namespace App\Models\Frota;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Combustível + fatores de emissão de CO₂ (referência nacional, global).
 * Ver migration 2026_07_09_130000. NÃO é Tenantable — é dado de referência.
 */
class Combustivel extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'combustiveis';

    protected $fillable = [
        'nome', 'fator_fossil', 'fator_biogenico', 'perc_biogenico', 'ativo', 'ordem',
        'perfil_emissao', 'fonte_fatores', 'referencia_fatores',
    ];

    protected $casts = [
        'fator_fossil' => 'decimal:4',
        'fator_biogenico' => 'decimal:4',
        'perc_biogenico' => 'decimal:4',
        'ativo' => 'boolean',
        'ordem' => 'integer',
    ];

    protected $appends = ['periodos_emissao'];

    public function getPeriodosEmissaoAttribute(): array
    {
        return config('frota_emissoes.perfis.'.$this->perfil_emissao.'.periodos')
            ?? [['inicio' => null, 'fim' => null, 'fracao' => (float) $this->perc_biogenico]];
    }

    public function fracaoBiogenica(\DateTimeInterface|string|null $data = null): ?float
    {
        $date = Carbon::parse($data ?? now())->toDateString();
        foreach ($this->periodos_emissao as $period) {
            if ((! $period['inicio'] || $date >= $period['inicio']) && (! $period['fim'] || $date <= $period['fim'])) {
                return $period['fracao'];
            }
        }

        return null;
    }

    public function co2FossilPorLitro(\DateTimeInterface|string|null $data = null): ?float
    {
        $fraction = $this->fracaoBiogenica($data);

        return $fraction === null ? null : (1 - $fraction) * (float) $this->fator_fossil;
    }

    public function co2BiogenicoPorLitro(\DateTimeInterface|string|null $data = null): ?float
    {
        $fraction = $this->fracaoBiogenica($data);

        return $fraction === null ? null : $fraction * (float) $this->fator_biogenico;
    }
}
