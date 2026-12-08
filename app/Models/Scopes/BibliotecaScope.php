<?php

namespace App\Models\Scopes;

use App\Helpers\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtro de tabelas "biblioteca": registros padrão (company_id vazio), que todas as
 * empresas leem, mais os registros próprios da empresa atual.
 *
 * - Com empresa selecionada: padrão + da empresa.
 * - Sem empresa, Administrador Master (super_admin): tudo.
 * - Sem empresa, qualquer outro usuário: só o padrão.
 * - Comandos e filas sem empresa: tudo (mesmo comportamento do CompanyScope).
 */
class BibliotecaScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $coluna = $model->getTable().'.company_id';
        $empresa = CompanyContext::id();

        if ($empresa) {
            $builder->where(fn (Builder $q) => $q->whereNull($coluna)->orWhere($coluna, $empresa));

            return;
        }

        if (app()->runningInConsole() || auth()->user()?->type === 'super_admin') {
            return;
        }

        $builder->whereNull($coluna);
    }
}
