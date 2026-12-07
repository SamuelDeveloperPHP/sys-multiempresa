<?php

namespace App\Services\Frota;

use App\Helpers\CompanyContext;
use App\Models\Frota\Romaneio;
use App\Models\Frota\VeiculoLocacao;
use App\Models\User;

class RomaneioAccess
{
    public function manager(User $user, string $ability, ?Romaneio $record = null, bool $approval = false): void
    {
        $company = CompanyContext::id();
        abort_unless($company && $user->is_active && $user->companies()->whereKey($company)->exists(), 403);
        abort_unless($user->hasModulePermission($company, $approval ? 'frota.romaneios-aprovacoes' : 'frota.romaneios', $ability), 403);
        if ($record) {
            abort_unless($record->company_id === $company, 404);
            $this->branches($user, $record->movimentacao);
        }
    }

    public function branches(User $user, ?VeiculoLocacao $movement): void
    {
        abort_unless($movement && $movement->company_id === CompanyContext::id(), 404);
        foreach (array_filter([$movement->id_obra, $movement->id_obraDestino]) as $id) {
            abort_unless($user->obrasForCompany(CompanyContext::id())->whereKey($id)->exists(), 403);
        }
    }

    public function driver(User $user, VeiculoLocacao $movement): bool
    {
        $employee = $movement->id_funcionario ?: $movement->id_funcionario_destino;
        return $user->is_active && in_array($user->type, ['motorista', 'admin', 'manager', 'super_admin'], true) && $employee && $user->companies()->whereKey($movement->company_id)->exists()
            && $user->funcionario()->withoutGlobalScopes()->where('funcionarios.company_id', $movement->company_id)->whereNull('funcionarios.deleted_at')->where('funcionarios.id', $employee)->wherePivot('company_id', $movement->company_id)->exists();
    }
}
