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

    protected $table = 'frota_defeitos';

    protected $fillable = [
        'company_id', 'obra_id', 'veiculo_id', 'modelo_3d_id', 'user_id',
        'parte_nome', 'componente', 'tipo', 'descricao', 'ponto_modelo', 'ponto_local',
        'latitude', 'longitude', 'precisao_m', 'geo_erro',
        'status', 'lido', 'registrado_em', 'manutencao_id', 'client_uuid',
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
    ];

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
