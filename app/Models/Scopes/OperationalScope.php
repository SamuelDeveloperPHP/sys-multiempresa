<?php

namespace App\Models\Scopes;

use App\Support\OperationalContext;
use Illuminate\Database\Eloquent\{Builder, Model, Scope};

class OperationalScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (OperationalContext::enabled() && OperationalContext::branch() && $model->getTable() === 'veiculos' && request()->routeIs('admin.frota.locacoes.show')) {
            $branch = OperationalContext::branch();
            $builder->where(function ($q) use ($branch) {
                $q->where('veiculos.obra_id', $branch)->orWhereIn('veiculos.id', \Illuminate\Support\Facades\DB::table('veiculos_locacaos')->select('veiculo_id')->where('company_id', \App\Helpers\CompanyContext::id())->where('id_obraDestino', $branch)->whereNull('deleted_at'));
            });
            return;
        }
        if (OperationalContext::enabled()) OperationalContext::apply($builder, $model->getTable(), OperationalContext::branch());
    }
}
