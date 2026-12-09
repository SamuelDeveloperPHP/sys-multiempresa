<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use App\Helpers\CompanyContext;

/**
 * Filtro automático por empresa dos models com Tenantable.
 *
 * - Com empresa selecionada: só os registros dela.
 * - Comandos e filas sem empresa: tudo (rodam fora de qualquer empresa).
 * - Navegador sem empresa, Administrador Master (super_admin): tudo.
 * - Navegador sem empresa, qualquer outro usuário ou visitante: nada.
 *
 * As telas do painel e do app passam pelo middleware 'company', que sempre
 * escolhe uma empresa; o caso "sem empresa" sobra para rotas de fora dele.
 */
class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        if (app()->runningInConsole() && !CompanyContext::hasCurrent()) {
            return;
        }

        $companyId = CompanyContext::id();

        if ($companyId) {
            $builder->where($model->getTable() . '.company_id', $companyId);

            return;
        }

        if (auth()->user()?->type === 'super_admin') {
            return;
        }

        $builder->whereRaw('1 = 0');
    }
}
