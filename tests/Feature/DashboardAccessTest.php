<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Frota\VeiculoIpva;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Frota\AdminFrotaTestCase;

class DashboardAccessTest extends AdminFrotaTestCase
{
    public function test_first_dashboard_response_already_contains_the_selected_company_and_authorized_menu(): void
    {
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company, 'user');
        $this->concederPermissao($user, $company, 'dashboard');
        $this->concederPermissao($user, $company, 'admin.frota.veiculos.index');
        $otherCompany = $this->criarEmpresa('Outra empresa');
        $this->concederPermissao($user, $otherCompany, 'admin.frota.pneus.index');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('auth.company.id', $company->id)
                ->where('auth.menuSections', fn ($sections) => collect($sections)->contains('route_name', 'admin.frota.veiculos.index')
                    && ! collect($sections)->contains('route_name', 'admin.frota.pneus.index')));
    }

    public function test_paid_ipva_and_other_company_records_do_not_become_dashboard_alerts(): void
    {
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company, 'user');
        $this->concederPermissao($user, $company, 'dashboard');
        $vehicle = $this->criarVeiculo($company);
        $otherCompany = $this->criarEmpresa('Outra empresa');
        $otherVehicle = $this->criarVeiculo($otherCompany);
        foreach ([
            [$company, $vehicle, now()->toDateString()],
            [$company, $vehicle, null],
            [$otherCompany, $otherVehicle, null],
        ] as [$owner, $item, $paid]) {
            VeiculoIpva::withoutGlobalScopes()->create([
                'company_id' => $owner->id,
                'veiculo_id' => $item->id,
                'referencia_ano' => now()->year,
                'valor' => 120,
                'data_de_vencimento' => now()->subDays(5)->toDateString(),
                'data_de_pagamento' => $paid,
            ]);
        }

        $this->comContexto($user, $company)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('vencimentos', 1)
                ->where('vencimentos.0.tipo', 'IPVA')
                ->where('vencimentos.0.veiculo_id', $vehicle->id));
    }

    public function test_master_admin_with_permission_reaches_dashboard(): void
    {
        $company = $this->criarEmpresa();
        $master = $this->criarUsuario($company, 'super_admin');
        $this->concederPermissao($master, $company, 'dashboard');

        $this->comContexto($master, $company)->get(route('dashboard'))->assertOk();
    }

    public function test_migration_reactivates_dashboard_disabled_before_explicit_permissions(): void
    {
        $company = $this->criarEmpresa();
        $master = $this->criarUsuario($company, 'super_admin');
        $permission = $this->concederPermissao($master, $company, 'dashboard');
        Module::whereKey($permission->module_id)->update(['is_active' => false]);

        $this->comContexto($master, $company)->get(route('dashboard'))->assertForbidden();

        $migration = require database_path('migrations/2026_11_25_000001_reativar_modulo_dashboard.php');
        $migration->up();

        $this->comContexto($master, $company)->get(route('dashboard'))->assertOk();
    }

    public function test_dashboard_module_cannot_be_disabled_renamed_or_removed(): void
    {
        $company = $this->criarEmpresa();
        $master = $this->criarUsuario($company, 'super_admin');
        $dashboard = Module::findOrFail($this->concederPermissao($master, $company, 'dashboard')->module_id);
        $this->concederPermissao($master, $company, 'admin.modules.index', ['list', 'edit', 'delete']);
        $this->comContexto($master, $company);

        $payload = [
            'name' => 'Dashboard', 'slug' => $dashboard->slug, 'route_name' => 'dashboard',
            'is_active' => false, 'show_in_menu' => false,
        ];
        $this->put(route('admin.modules.update', $dashboard), $payload)->assertSessionHasErrors('is_active');
        $this->put(route('admin.modules.update', $dashboard), array_merge($payload, [
            'is_active' => true, 'route_name' => 'outra.rota',
        ]))->assertSessionHasErrors('route_name');
        $this->delete(route('admin.modules.destroy', $dashboard))->assertSessionHasErrors('error');

        $this->assertDatabaseHas('modules', ['id' => $dashboard->id, 'is_active' => 1, 'route_name' => 'dashboard']);

        // Ocultar do menu continua permitido.
        $this->put(route('admin.modules.update', $dashboard), array_merge($payload, ['is_active' => true]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('modules', ['id' => $dashboard->id, 'is_active' => 1, 'show_in_menu' => 0]);
    }
}
