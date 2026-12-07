<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Obra;
use App\Helpers\CompanyContext;
use App\Models\Scopes\CompanyScope;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $company = CompanyContext::current();
        abort_unless($company && CompanyContext::userCanAccess($company), 403);
        return Inertia::render('Admin/Companies/Show', [
            'company' => $company,
            'canManage' => $request->user()->type === 'super_admin',
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->type === 'super_admin', 403);
        $isAdmin = $this->isAdminRoute($request);

        return Inertia::render('Admin/Companies/Create', [
            'pageTitle' => 'Nova Empresa',
            'formAction' => $isAdmin ? route('companies.store') : route('companies.setup.store'),
            'cancelRoute' => $isAdmin ? 'companies.index' : 'companies.select',
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->type === 'super_admin', 403);
        $validated = $request->validate([
            'name'          => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'razao_social'  => 'nullable|string|max:255',
            'cnpj'          => 'nullable|string|max:20',
            'cep'           => 'nullable|string|max:10',
            'endereco'      => 'nullable|string|max:255',
            'numero'        => 'nullable|string|max:50',
            'bairro'        => 'nullable|string|max:255',
            'cidade'        => 'nullable|string|max:255',
            'estado'        => 'nullable|string|max:2',
            'email'         => 'nullable|email|max:255',
            'celular'       => 'nullable|string|max:20',
            'is_active'     => 'nullable|boolean',
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        if (!isset($validated['is_active'])) {
            $validated['is_active'] = true;
        }

        $company = Company::create($validated);

        // vincula o usuário logado como owner
        $request->user()->companies()->syncWithoutDetaching([
            $company->id => ['role' => 'owner'],
        ]);

        $route = $request->routeIs('companies.store')
            ? 'companies.index'
            : 'companies.select';

        return redirect()->route($route)->with('message', 'Empresa cadastrada!');
    }

    public function select(Request $request)
    {
        $user = $request->user();
        
        $companies = $user->companies()->where('companies.is_active', true)
            ->withExists(['obras as has_branches' => fn ($q) => $q->withoutGlobalScope(CompanyScope::class)])
            ->orderBy('name')->get();
        foreach ($companies as $company) {
            $linked = $user->obras()->withoutGlobalScope(CompanyScope::class)->where('obras.company_id', $company->id)->pluck('obras.id');
            // Quem já pode listar o cadastro de filiais vê também unidades sem vínculo,
            // mas isso não concede selecioná-las ou operar seus registros.
            $canInspect = $user->modulePermissions()->withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company->id)->where('can_list', true)
                ->whereHas('module', fn ($q) => $q->where('is_active', true)->where('route_name', 'admin.obras.index'))->exists();
            $branches = Obra::withoutGlobalScope(CompanyScope::class)->where('company_id', $company->id)->orderBy('nome_fantasia')
                ->when(!$canInspect, fn ($q) => $q->whereIn('id', $linked))->get(['id', 'company_id', 'nome_fantasia', 'codigo_obra']);
            $company->setRelation('obras', $branches->each(fn ($branch) => $branch->setAttribute('can_select', $linked->contains($branch->id))));
            $company->setAttribute('can_inspect_branches', $canInspect);
        }

        return Inertia::render('Admin/Companies/Select', [
            'companies' => $companies,
            'currentCompanyId' => CompanyContext::id(),
            'currentBranchId' => session('current_obra_id'),
        ]);
    }

    public function set(Request $request)
    {
        $previousContext = \App\Support\OperationalContext::key();
        $validated = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'obra_id'    => ['nullable', 'integer', Rule::exists('obras', 'id')->where('company_id', $request->input('company_id'))->whereNull('deleted_at')],
        ]);

        $user = $request->user();
        $companyId = (int) $validated['company_id'];

        if (!CompanyContext::userCanAccess($companyId)) {
            abort(403, 'Você não tem acesso a esta empresa.');
        }

        if (!empty($validated['obra_id'])) {
            $obra = Obra::withoutGlobalScope(CompanyScope::class)
                ->whereKey((int) $validated['obra_id'])
                ->where('company_id', $companyId)
                ->first();

            $canAccessObra = $obra && (
                $user->obras()->withoutGlobalScope(CompanyScope::class)->whereKey($obra->id)->where('company_id', $companyId)->exists()
            );

            if (!$canAccessObra) {
                abort(403, 'Você não tem acesso a esta filial.');
            }
        }

        abort_unless(Company::whereKey($companyId)->where('is_active', true)->exists(), 403);
        session(['current_company_id' => $companyId]);
        
        if ($request->filled('obra_id')) {
            session(['current_obra_id' => (int) $validated['obra_id']]);
        } else {
            session()->forget('current_obra_id');
        }

        // Uma URL pretendida do ambiente anterior não deve ser reutilizada
        // depois de escolher outra empresa/filial.
        session()->forget('url.intended');
        \App\Support\OperationalContext::flashChange($previousContext);
        if ($request->header('X-Inertia')) return Inertia::location(route('dashboard'));
        return redirect()->route('dashboard')->with('message', 'Ambiente selecionado com sucesso!');
    }

    public function show(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        return Inertia::render('Admin/Companies/Show', [
            'company' => $company,
            'canManage' => $request->user()->type === 'super_admin',
        ]);
    }

    public function edit(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        abort_unless($request->user()->type === 'super_admin', 403);
        return Inertia::render('Admin/Companies/Edit', [
            'company' => $company
        ]);
    }

    public function update(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        abort_unless($request->user()->type === 'super_admin', 403);
        $validated = $request->validate([
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=4096,max_height=4096',
            'name'          => 'required|string|max:255',
            'nome_fantasia' => 'nullable|string|max:255',
            'razao_social'  => 'nullable|string|max:255',
            'cnpj'          => 'nullable|string|max:20',
            'cep'           => 'nullable|string|max:10',
            'endereco'      => 'nullable|string|max:255',
            'numero'        => 'nullable|string|max:50',
            'bairro'        => 'nullable|string|max:255',
            'cidade'        => 'nullable|string|max:255',
            'estado'        => 'nullable|string|max:2',
            'email'         => 'nullable|email|max:255',
            'celular'       => 'nullable|string|max:20',
            'is_active'     => 'nullable|boolean',
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        unset($validated['logo']);
        $oldLogo = $company->logo_path;
        if ($request->hasFile('logo')) {
            $validated['logo_path'] = $request->file('logo')->store('company-logos', 'local');
        }
        try {
            $company->update($validated);
        } catch (\Throwable $exception) {
            if (isset($validated['logo_path'])) Storage::disk('local')->delete($validated['logo_path']);
            throw $exception;
        }
        if (isset($validated['logo_path']) && $oldLogo && str_starts_with($oldLogo, 'company-logos/')) {
            Storage::disk('local')->delete($oldLogo);
        }

        return redirect()
            ->route('companies.index')
            ->with('message', 'Empresa atualizada com sucesso.');
    }

    public function destroy(Request $request, Company $company)
    {
        $this->authorizeCompany($company);
        abort_unless($request->user()->type === 'super_admin', 403);
        if ((int) session('current_company_id') === (int) $company->id) {
            session()->forget('current_company_id');
        }

        $company->delete();

        return redirect()
            ->route('companies.index')
            ->with('message', 'Empresa removida com sucesso.');
    }

    public function logo(Company $company)
    {
        $this->authorizeCompany($company);
        abort_unless($company->logo_path, 404);
        $disk = str_starts_with($company->logo_path, 'company-logos/') ? 'local' : 'public';
        abort_unless(Storage::disk($disk)->exists($company->logo_path), 404);
        return Storage::disk($disk)->response($company->logo_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function authorizeCompany(Company $company): void
    {
        abort_unless((int) CompanyContext::id() === (int) $company->id && CompanyContext::userCanAccess($company), 403);
    }

    private function isAdminRoute(Request $request): bool
    {
        return $request->routeIs(
            'companies.index',
            'companies.create',
            'companies.store',
            'companies.show',
            'companies.edit',
            'companies.update',
            'companies.destroy',
        );
    }
}
