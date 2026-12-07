<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Frota\AdminFrotaTestCase;

class CompanyProfileTest extends AdminFrotaTestCase
{
    protected function concederPermissao(\App\Models\User $user, Company $company, string $routeName, array $abilities = ['list']): \App\Models\ModulePermission
    {
        $module = \App\Models\Module::where('route_name', $routeName)->firstOrFail();
        $permissions = array_fill_keys(['can_list', 'can_view', 'can_create', 'can_edit', 'can_delete'], false);
        foreach ($abilities as $ability) $permissions['can_'.$ability] = true;
        return \App\Models\ModulePermission::withoutGlobalScopes()->create($permissions + ['user_id' => $user->id, 'company_id' => $company->id, 'module_id' => $module->id]);
    }
    public function test_company_index_shows_only_the_current_company_profile(): void
    {
        $company = $this->criarEmpresa();
        $other = $this->criarEmpresa('Outra empresa');
        $user = $this->criarUsuario($company, 'user');
        $this->concederPermissao($user, $company, 'companies.index', ['list', 'view']);
        $this->comContexto($user, $company)->get(route('companies.index'))->assertOk()
            ->assertInertia(fn(AssertableInertia $page) => $page->component('Admin/Companies/Show')
                ->where('company.id', $company->id)->where('canManage', false)->missing('companies'));
        $this->get(route('companies.show', $other))->assertForbidden();
    }

    public function test_only_system_admin_can_change_company_even_with_module_edit_permission(): void
    {
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company, 'admin');
        $this->concederPermissao($user, $company, 'companies.index', ['list', 'view', 'edit', 'create', 'delete']);
        $this->comContexto($user, $company)->get(route('companies.edit', $company))->assertForbidden();
        $this->put(route('companies.update', $company), ['name' => 'Alterado'])->assertForbidden();
        $this->post(route('companies.store'), ['name' => 'Indevida'])->assertForbidden();
        $this->delete(route('companies.destroy', $company))->assertForbidden();
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'name' => 'Empresa Frota', 'deleted_at' => null]);
    }

    public function test_system_admin_can_upload_replace_and_view_logo_without_cross_tenant_access(): void
    {
        Storage::fake('local');
        $company = $this->criarEmpresa();
        $admin = $this->criarUsuario($company, 'super_admin');
        $this->concederPermissao($admin, $company, 'companies.index', ['list', 'view', 'edit']);
        $this->comContexto($admin, $company)->post(route('companies.update', $company), [
            '_method' => 'put', 'name' => 'Empresa Fictícia', 'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect(route('companies.index'))->assertSessionHasNoErrors();
        $path = $company->fresh()->logo_path;
        Storage::disk('local')->assertExists($path);
        $this->get(route('companies.logo', $company))->assertOk();
        $this->put(route('companies.update', $company), ['name' => 'Empresa Fictícia'])->assertSessionHasNoErrors();
        $this->assertSame($path, $company->fresh()->logo_path);
        $this->post(route('companies.update', $company), [
            '_method' => 'put', 'name' => 'Empresa Fictícia', 'logo' => UploadedFile::fake()->image('nova.png'),
        ])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        Storage::disk('local')->assertExists($company->fresh()->logo_path);
        $other = $this->criarEmpresa('Outra empresa');
        $this->put(route('companies.update', $other), ['name' => 'Indevida'])->assertForbidden();
        $this->get(route('companies.logo', $other))->assertForbidden();
    }

    public function test_logo_rejects_non_images(): void
    {
        $company = $this->criarEmpresa();
        $admin = $this->criarUsuario($company, 'super_admin');
        $this->concederPermissao($admin, $company, 'companies.index', ['edit']);
        $this->comContexto($admin, $company)->put(route('companies.update', $company), [
            'name' => $company->name, 'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('logo');
    }
}
