<?php

namespace App\Services;

use App\Models\{Obra, User};
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class UserBranchAccess
{
    public function form(User $actor, array $companyIds, ?User $target, ?int $localCompany): array
    {
        $allowed = $actor->obras()->withoutGlobalScope(CompanyScope::class)->whereIn('obras.company_id', $companyIds)->pluck('obras.id');
        $branches = Obra::withoutGlobalScope(CompanyScope::class)->whereIn('company_id', $companyIds)
            ->orderBy('nome_fantasia')->get(['id', 'company_id', 'nome_fantasia', 'codigo_obra']);
        return [
            'branchOptions' => $branches->each(fn ($branch) => $branch->setAttribute('can_assign', $localCompany === null || $allowed->contains($branch->id))),
            'selectedBranches' => $target ? $target->obras()->withoutGlobalScope(CompanyScope::class)->whereIn('obras.company_id', array_intersect($companyIds, $target->companies()->pluck('companies.id')->all()))->pluck('obras.id') : [],
        ];
    }

    /** Called inside the account transaction, after validating company membership. */
    public function sync(Request $request, User $target, ?int $localCompany): void
    {
        $companyIds = $target->companies()->pluck('companies.id')->all();
        $existing = $target->obras()->withoutGlobalScope(CompanyScope::class)->get(['obras.id', 'obras.company_id']);
        $before = $existing->pluck('id')->all();
        $desired = $before;
        if ($request->exists('branches')) {
            $requested = array_map('intval', $request->input('branches', []));
            $rows = Obra::withoutGlobalScope(CompanyScope::class)->whereIn('id', $requested)
                ->whereIn('company_id', $localCompany ? [$localCompany] : $companyIds)->get(['id', 'company_id']);
            if ($rows->count() !== count($requested)) throw ValidationException::withMessages(['branches' => 'Selecione apenas filiais das empresas vinculadas ao usuário.']);
            if ($localCompany) {
                $current = $existing->where('company_id', $localCompany)->pluck('id')->all();
                $changed = array_merge(array_diff($requested, $current), array_diff($current, $requested));
                $delegable = $request->user()->obras()->withoutGlobalScope(CompanyScope::class)->where('obras.company_id', $localCompany)->pluck('obras.id')->all();
                abort_if(array_diff($changed, $delegable), 403, 'Você só pode alterar vínculos das filiais às quais tem acesso.');
                $desired = array_merge($existing->where('company_id', '!=', $localCompany)->pluck('id')->all(), $requested);
            } else {
                $desired = $requested;
            }
        }
        // Even an older client that omits branches must revoke links of removed companies.
        $desired = Obra::withoutGlobalScope(CompanyScope::class)->whereIn('id', $desired)->whereIn('company_id', $companyIds)->pluck('id')->all();
        sort($before); sort($desired);
        if ($before === $desired) return;
        $pivot = [];
        foreach ($desired as $id) $pivot[$id] = ['role' => $existing->firstWhere('id', $id)?->pivot->role ?? 'member'];
        $target->obras()->sync($pivot);
        log_activity('user_branch_access_updated', ['module' => 'user-permissions', 'before' => ['filiais' => $before], 'after' => ['filiais' => $desired]], $target);
    }
}
