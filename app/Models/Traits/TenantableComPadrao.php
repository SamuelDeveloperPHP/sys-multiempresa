<?php

namespace App\Models\Traits;

use App\Helpers\CompanyContext;
use App\Models\Company;
use App\Models\Scopes\BibliotecaScope;

/**
 * Para tabelas "biblioteca": registros padrão (company_id vazio) visíveis a todas as
 * empresas, mais os próprios de cada empresa. Ver BibliotecaScope.
 *
 * Diferente do Tenantable, NÃO preenche company_id sozinho: quem cria um registro
 * padrão (Master, comando de importação) deixa vazio; o controller da empresa
 * preenche com a empresa atual.
 */
trait TenantableComPadrao
{
    protected static function bootTenantableComPadrao(): void
    {
        static::addGlobalScope(new BibliotecaScope);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function ehPadrao(): bool
    {
        return $this->company_id === null;
    }

    /** A empresa atual pode alterar ou excluir este registro? (o padrão, nunca) */
    public function pertenceAEmpresaAtual(): bool
    {
        return $this->company_id !== null && (int) $this->company_id === CompanyContext::id();
    }
}
