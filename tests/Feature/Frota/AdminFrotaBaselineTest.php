<?php

namespace Tests\Feature\Frota;

use Inertia\Testing\AssertableInertia as Assert;

class AdminFrotaBaselineTest extends AdminFrotaTestCase
{
    public function test_vehicle_details_keep_cost_categories_scoped_to_the_vehicle(): void
    {
        $company = $this->criarEmpresa();
        $user = $this->criarUsuario($company);
        $this->concederPermissao($user, $company, 'admin.frota.veiculos.index', ['list', 'view']);
        $vehicle = $this->criarVeiculo($company);
        \App\Models\Frota\VeiculoManutencao::create(['company_id' => $company->id, 'veiculo_id' => $vehicle->id, 'valor_do_servico' => 125]);
        \App\Models\Frota\VeiculoPreventivaItemRealizada::create(['company_id' => $company->id, 'id_veiculo' => $vehicle->id, 'total_valor_servico' => 300]);
        \App\Models\Frota\VeiculoAbastecimento::create(['company_id' => $company->id, 'veiculo_id' => $vehicle->id, 'quantidade' => 10, 'valor_total' => 60]);
        $other = $this->criarVeiculo($company);
        \App\Models\Frota\VeiculoManutencao::create(['company_id' => $company->id, 'veiculo_id' => $other->id, 'valor_do_servico' => 9999]);
        $this->comContexto($user, $company)->get(route('admin.frota.veiculos.show', $vehicle))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Frota/Veiculos/Show')
                ->where('veiculo.id', $vehicle->id)->where('resumo_custos.corretivas', 125)
                ->where('resumo_custos.preventivas', 300)->where('resumo_custos.abastecimentos', 60)
                ->where('maior_valor.quilometragem_nova', null));
    }

    public function test_listagem_admin_respeita_permissao_e_empresa_atual(): void
    {
        $empresaAtual = $this->criarEmpresa('Empresa Atual');
        $outraEmpresa = $this->criarEmpresa('Outra Empresa');
        $usuario = $this->criarUsuario($empresaAtual);

        $this->concederPermissao(
            $usuario,
            $empresaAtual,
            'admin.frota.veiculos.index',
            ['list'],
        );

        $this->criarVeiculo($empresaAtual, ['prefixo' => 'VISIVEL']);
        $this->criarVeiculo($outraEmpresa, ['prefixo' => 'OCULTO']);

        $this->comContexto($usuario, $empresaAtual)
            ->get(route('admin.frota.veiculos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Frota/Veiculos/Index')
                ->has('veiculos.data', 1)
                ->where('veiculos.data.0.prefixo', 'VISIVEL')
            );
    }
}
