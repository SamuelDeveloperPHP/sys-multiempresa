<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Resolve depois dos middlewares de rota definirem a empresa atual.
            'auth' => fn () => $this->authenticationData($request),
            'flash' => [
                'context_changed' => fn () => $request->session()->get('context_changed'),
                'message'              => fn () => $request->session()->get('message'),
                'success'              => fn () => $request->session()->get('success'),
                'error'                => fn () => $request->session()->get('error'),
                'warning'              => fn () => $request->session()->get('warning'),
                'info'                 => fn () => $request->session()->get('info'),
                'comprovante_lote_ids' => fn () => $request->session()->get('comprovante_lote_ids'),
                'comprovante_mov_id'   => fn () => $request->session()->get('comprovante_mov_id'),
                'two_factor_recovery_codes' => fn () => $request->session()->get('two_factor_recovery_codes'),
            ],
        ];
    }

    protected function authenticationData(Request $request): array
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        $company = \App\Helpers\CompanyContext::current();

        $menuSections = [];
        if ($user && $company) {
            $query = \App\Models\Module::query()
                ->active()
                ->showInMenu()
                ->orderBy('parent_id')
                ->orderBy('sort_order')
                ->orderBy('name');

            $query->whereHas('permissions', function ($q) use ($user, $company) {
                $q->where('user_id', $user->id)
                  ->where('company_id', $company->id)
                  ->where('can_list', true);
            });

            $modules = $query->get();
            $roots    = $modules->where('parent_id', null)->values();
            $children = $modules->where('parent_id', '!=', null)->groupBy('parent_id');

            foreach ($roots as $root) {
                $childrenForRoot = $children->get($root->id, collect());
                $items = $childrenForRoot->map(function ($child) {
                    return [
                        'label'      => $child->name,
                        'route_name' => $child->route_name,
                        'icon'       => $child->icon,
                    ];
                })->values()->all();

                $menuSections[] = [
                    'label'      => $root->name,
                    'icon'       => $root->icon,
                    'route_name' => $root->route_name,
                    'items'      => $items,
                ];
            }
        }

        // Política biométrica — quantas credenciais WebAuthn ativas o user tem.
        // Banner global no AuthenticatedLayout alerta se < 2.
        $biometricStatus = null;
        if ($user) {
            try {
                $count = \Laragear\WebAuthn\Models\WebAuthnCredential::query()
                    ->where('authenticatable_type', get_class($user))
                    ->where('authenticatable_id', $user->id)
                    ->whereNull('disabled_at')
                    ->count();
                $biometricStatus = [
                    'total'            => $count,
                    'atende_requisito' => $count >= 2,
                ];
            } catch (\Throwable $e) {
                // Sem tabela / sem laragear — ignora silenciosamente
            }
        }

        // Avisos do sino do painel (o app de campo /mobile não mostra o sino).
        $avisos = null;
        if ($user instanceof \App\Models\User && $company && ! $request->is('mobile', 'mobile/*')) {
            try {
                $avisos = ['defeitos3d' => \App\Services\Frota\AvisosDefeitos3D::contar($user)];
            } catch (\Throwable $e) {
                // Sem a tabela do módulo (migration pendente): o painel abre sem o aviso.
            }
        }

        $twoFactor = null;
        if ($user instanceof \App\Models\User) {
            $twoFactor = [
                'required' => \App\Support\TwoFactorAuthentication::required($user),
                'enabled' => \App\Support\TwoFactorAuthentication::enabled($user),
                'verified' => \App\Support\TwoFactorAuthentication::verified($request, $user),
            ];
        }

        return [
            'user' => $user,
            'company' => $company,
            'branch' => $company ? \App\Helpers\ObraContext::current()?->only(['id', 'nome_fantasia', 'codigo_obra']) : null,
            'operationalContext' => $user && $company ? $this->contextChoices($user, $company) : null,
            'menuSections' => $menuSections,
            'biometric_status' => $biometricStatus,
            'two_factor' => $twoFactor,
            'avisos' => $avisos,
        ];
    }
    private function contextChoices($user, $company): array
    {
        $choices = [];
        foreach ($user->companies()->where('companies.is_active', true)->orderBy('name')->get(['companies.id','name']) as $item) {
            $choices[] = ['value' => $item->id.':company', 'label' => $item->name.' · Visão geral da empresa'];
            $branches = $user->obras()->withoutGlobalScope(\App\Models\Scopes\CompanyScope::class)->where('obras.company_id', $item->id)->orderBy('nome_fantasia')->get(['obras.id','nome_fantasia']);
            foreach ($branches as $branch) $choices[] = ['value' => $item->id.':'.$branch->id, 'label' => $item->name.' · '.$branch->nome_fantasia];
        }
        return ['key' => \App\Support\OperationalContext::key(), 'value' => $company->id.':'.(session('current_obra_id') ?: 'company'), 'choices' => $choices];
    }
}
