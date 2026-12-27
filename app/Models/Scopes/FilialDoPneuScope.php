<?php

namespace App\Models\Scopes;

use App\Models\Frota\PneuOperacao;
use App\Support\OperationalContext;
use Illuminate\Database\Eloquent\{Builder, Model, Scope};
use Illuminate\Support\Facades\DB;

/**
 * Com uma filial ativa na tela, só o que é de pneu dela: vale a filial atual do pneu (pneus.obra_id).
 * O que não tem pneu, ou é de pneu sem filial, aparece só na visão da empresa.
 *
 * Não está em config/operational_context.php porque lá a gravação também seria recusada, e a avaliação
 * dos alertas, que roda depois de cada operação, precisa atualizar os da empresa inteira.
 */
class FilialDoPneuScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! $filial = OperationalContext::branch()) {
            return;
        }
        if ($model instanceof PneuOperacao) {
            $builder->whereHas('itens'); // os itens já vêm filtrados por este mesmo escopo
        } else {
            $builder->whereIn($model->qualifyColumn('pneu_id'), DB::table('pneus')->select('id')->where('obra_id', $filial));
        }
    }
}
