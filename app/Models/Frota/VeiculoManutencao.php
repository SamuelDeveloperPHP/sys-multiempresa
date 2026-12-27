<?php

namespace App\Models\Frota;

use App\Models\Traits\Tenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VeiculoManutencao extends Model
{
    use HasFactory, SoftDeletes, Tenantable;

    protected $table = 'veiculo_manutencaos';

    protected $fillable = [
        'company_id', 'veiculo_id', 'fornecedor_id', 'servico_id', 'id_obra', 'id_usuario',
        'tipo', 'valor_do_servico', 'notas_fiscais',
        'quilometragem_atual', 'quilometragem_nova', 'horimetro_atual', 'horimetro_proximo',
        'data_de_execucao', 'data_previsao_termino', 'data_conclusao', 'data_de_vencimento',
        'descricao', 'situacao', 'status', 'arquivo',
        'user_create', 'user_edit',
    ];

    protected $casts = [
        'valor_do_servico'      => 'decimal:2',
        'notas_fiscais'         => 'array',
        'data_de_execucao'      => 'date',
        'data_previsao_termino' => 'date',
        'data_conclusao'        => 'date',
        'data_de_vencimento'    => 'date',
        'situacao'              => 'integer',
    ];

    protected static function booted(): void
    {
        // Os defeitos 3D ligados acompanham a manutenção, seja qual for a tela que a alterou.
        static::updated(function (self $m) {
            if ($m->wasChanged('situacao')) {
                app(\App\Services\Frota\Defeitos\TratamentoDefeitos::class)->aoMudarManutencao($m, (int) $m->getOriginal('situacao'));
            }
        });
        static::deleted(fn (self $m) => app(\App\Services\Frota\Defeitos\TratamentoDefeitos::class)->aoMudarManutencao($m, (int) $m->situacao, removida: true));
    }

    public function veiculo() { return $this->belongsTo(Veiculo::class, 'veiculo_id'); }
    public function fornecedor() { return $this->belongsTo(\App\Models\Fornecedor::class, 'fornecedor_id'); }
    public function obra() { return $this->belongsTo(\App\Models\Obra::class, 'id_obra'); }
    public function responsavel() { return $this->belongsTo(\App\Models\Funcionario::class, 'id_usuario'); }
}
