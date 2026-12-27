<?php

namespace App\Models\Frota;

use App\Models\Scopes\FilialDoPneuScope;
use App\Models\Traits\Tenantable;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

#[ScopedBy(FilialDoPneuScope::class)]
class PneuAlerta extends Model
{
    use Tenantable;

    public const SEVERIDADES = ['critico', 'atencao', 'informativo'];

    public const TIPOS = [
        'sulco'            => 'Sulco baixo',
        'pressao'          => 'Pressão fora da faixa',
        'sem_inspecao'     => 'Sem inspeção',
        'inspecao_vencida' => 'Inspeção vencida',
        'dot_vencido'      => 'Idade acima do limite',
        'dot_proximo'      => 'Perto do limite de idade',
        'dot_invalido'     => 'DOT inválido',
        'dot_ausente'      => 'Sem DOT',
        'limite_vidas'     => 'Limite de recapagens',
        'estoque_minimo'   => 'Estoque abaixo do mínimo',
        'medicao'          => 'Medição inconsistente',
    ];

    protected $table = 'pneu_alertas';

    protected $fillable = [
        'company_id', 'tipo', 'severidade', 'chave_aberta', 'pneu_id', 'veiculo_id', 'posicao', 'medida', 'mensagem',
        'aberto_em', 'agravado_em', 'avisado_em', 'reconhecido_em', 'reconhecido_por', 'reconhecido_obs', 'resolvido_em',
    ];

    protected $casts = [
        'aberto_em' => 'datetime', 'agravado_em' => 'datetime', 'avisado_em' => 'datetime',
        'reconhecido_em' => 'datetime', 'resolvido_em' => 'datetime',
    ];

    public function pneu()    { return $this->belongsTo(Pneu::class, 'pneu_id')->withTrashed(); }
    public function veiculo() { return $this->belongsTo(Veiculo::class, 'veiculo_id'); }
    public function quemReconheceu() { return $this->belongsTo(User::class, 'reconhecido_por'); }
}
