<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Defeito apontado numa peça do modelo 3D do veículo. Funciona como chamado:
 * a manutenção pode virar uma OS (VeiculoManutencao) ligada por manutencao_id.
 */
class Defeito extends Model
{
    use SoftDeletes, Tenantable;

    public const STATUS_ABERTO = 'aberto';
    public const STATUS_EM_ANDAMENTO = 'em_andamento';
    public const STATUS_RESOLVIDO = 'resolvido';
    public const STATUS_CANCELADO = 'cancelado';
    public const STATUS = [self::STATUS_ABERTO, self::STATUS_EM_ANDAMENTO, self::STATUS_RESOLVIDO, self::STATUS_CANCELADO];

    public const SITUACOES = [self::STATUS_ABERTO => 'Aberto', self::STATUS_EM_ANDAMENTO => 'Em andamento', self::STATUS_RESOLVIDO => 'Resolvido', self::STATUS_CANCELADO => 'Cancelado'];
    public const TRANSICOES = [
        self::STATUS_ABERTO       => [self::STATUS_EM_ANDAMENTO, self::STATUS_RESOLVIDO, self::STATUS_CANCELADO],
        self::STATUS_EM_ANDAMENTO => [self::STATUS_ABERTO, self::STATUS_RESOLVIDO, self::STATUS_CANCELADO],
        self::STATUS_RESOLVIDO    => [self::STATUS_ABERTO],
        self::STATUS_CANCELADO    => [self::STATUS_ABERTO],
    ];
    public const GRAVIDADES = ['critica', 'alta', 'media', 'baixa'];

    protected $table = 'frota_defeitos';

    protected $fillable = [
        'company_id', 'obra_id', 'veiculo_id', 'modelo_3d_id', 'user_id',
        'parte_nome', 'componente', 'tipo', 'descricao', 'gravidade', 'ponto_modelo', 'ponto_local',
        'latitude', 'longitude', 'precisao_m', 'geo_erro',
        'status', 'prazo_em', 'prazo_manual', 'responsavel_id', 'solucao', 'encerrado_em', 'encerrado_por', 'lido', 'registrado_em', 'manutencao_id', 'client_uuid',
        'user_create', 'user_edit',
    ];

    protected $casts = [
        'company_id'    => 'integer',
        'veiculo_id'    => 'integer',
        'ponto_modelo'  => 'array',
        'ponto_local'   => 'array',
        'latitude'      => 'float',
        'longitude'     => 'float',
        'precisao_m'    => 'float',
        'lido'          => 'boolean',
        'registrado_em' => 'datetime',
        'manutencao_id' => 'integer',
        'responsavel_id' => 'integer',
        'prazo_em'      => 'datetime',
        'prazo_manual'  => 'boolean',
        'encerrado_em'  => 'datetime',
    ];

    protected static function booted(): void
    {
        // Vale para o painel e para o app. App antigo não manda a gravidade: fica média até alguém avaliar.
        static::creating(function (Defeito $d) {
            $d->gravidade ??= 'media';
            $d->prazo_em ??= app(\App\Services\Frota\Defeitos\TratamentoDefeitos::class)->prazoAutomatico($d, now()->startOfSecond());
        });
    }

    public function emAberto(): bool
    {
        return in_array($this->status, [self::STATUS_ABERTO, self::STATUS_EM_ANDAMENTO], true);
    }

    public function vencido(): bool
    {
        return $this->emAberto() && $this->prazo_em?->isPast();
    }

    public function responsavel()
    {
        return $this->belongsTo(User::class, 'responsavel_id');
    }

    public function fotos()
    {
        return $this->hasMany(DefeitoFoto::class, 'defeito_id');
    }

    public function eventos()
    {
        return $this->hasMany(DefeitoEvento::class, 'defeito_id');
    }

    public function veiculo()
    {
        return $this->belongsTo(Veiculo::class, 'veiculo_id');
    }

    public function modelo3d()
    {
        return $this->belongsTo(Modelo3D::class, 'modelo_3d_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function manutencao()
    {
        return $this->belongsTo(VeiculoManutencao::class, 'manutencao_id');
    }
}
