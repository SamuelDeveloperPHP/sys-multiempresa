<?php

namespace Tests\Feature;

use Database\Seeders\FuncionariosDemonstracaoSeeder;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Frota\AdminFrotaTestCase;

class FuncionariosFilialTest extends AdminFrotaTestCase
{
    public function test_employee_list_filters_the_seven_employees_in_the_selected_branch(): void
    {
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company, 'user');
        $this->concederPermissao($user, $company, 'admin.funcionarios.index');
        $branches = app(FuncionariosDemonstracaoSeeder::class)->seedForCompany($company->id);
        $this->comContexto($user, $company)->get(route('admin.funcionarios.index', ['filial_id' => $branches[1]]))
            ->assertOk()->assertInertia(fn(AssertableInertia $page) => $page
                ->component('Admin/Funcionarios/Index')->has('funcionarios.data', 7)
                ->where('funcionarios.total', 7)
                ->where('funcionarios.data', fn($rows) => collect($rows)->every(fn($row) => $row['id_obra'] === $branches[1])));
    }
}
