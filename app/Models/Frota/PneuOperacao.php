<?php

namespace App\Models\Frota;

use App\Models\Scopes\FilialDoPneuScope;
use App\Models\Traits\Tenantable;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;

/** Registro de quem alterou um ou mais pneus, gravado na mesma transação da alteração. */
#[ScopedBy(FilialDoPneuScope::class)]
class PneuOperacao extends Model
{
    use Tenantable;

    public const TIPOS = [
        'cadastro' => 'Cadastro', 'edicao' => 'Edição', 'exclusao' => 'Exclusão', 'montagem' => 'Montagem', 'desmontagem' => 'Desmontagem',
        'rodizio' => 'Rodízio', 'troca' => 'Troca', 'inspecao' => 'Inspeção', 'recapagem' => 'Recapagem', 'conserto' => 'Conserto',
        'sucateamento' => 'Sucateamento', 'correcao_medicao' => 'Correção de medição', 'reconciliacao' => 'Correção de dados',
        'mudanca_filial' => 'Mudança de filial do veículo',
    ];

    protected $table = 'pneu_operacoes';

    protected $fillable = ['company_id', 'chave', 'tipo', 'origem', 'user_id', 'ator', 'veiculo_id', 'motivo', 'dados', 'resultado'];

    protected $casts = ['dados' => 'array', 'resultado' => 'array'];

    public function itens() { return $this->hasMany(PneuOperacaoItem::class, 'operacao_id'); }
    public function usuario() { return $this->belongsTo(User::class, 'user_id'); }
    public function veiculo() { return $this->belongsTo(Veiculo::class, 'veiculo_id')->withTrashed(); }
}
