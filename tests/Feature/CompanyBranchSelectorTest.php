<?php

namespace Tests\Feature;

use App\Helpers\{CompanyContext, ObraContext};
use App\Models\{Obra, Funcionario};
use App\Models\Frota\VeiculoLocacao;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Frota\AdminFrotaTestCase;

class CompanyBranchSelectorTest extends AdminFrotaTestCase
{
    public function test_company_without_branches_can_operate_and_inactive_companies_are_not_selectable(): void
    {
        $company=$this->criarEmpresa(); $inactive=$this->criarEmpresa(); $inactive->update(['is_active'=>false]);
        $user=$this->criarUsuario($company); $user->companies()->attach($inactive);
        $this->comContexto($user,$company)->get(route('companies.select'))->assertInertia(fn(Assert $page)=>$page->has('companies',1)->where('companies.0.has_branches',false)->has('companies.0.obras',0));
        $this->post(route('companies.set'),['company_id'=>$company->id])->assertRedirect(route('dashboard'))->assertSessionMissing('current_obra_id');
        $this->post(route('companies.set'),['company_id'=>$inactive->id])->assertForbidden()->assertSessionHas('current_company_id',$company->id);
    }

    public function test_catalog_permission_reveals_branches_without_granting_selection(): void
    {
        $company = $this->criarEmpresa(); $user = $this->criarUsuario($company, 'super_admin');
        $branch = Obra::create(['company_id' => $company->id, 'nome_fantasia' => 'Filial fictícia']);
        $this->concederPermissao($user, $company, 'admin.obras.index', ['list']);
        $this->comContexto($user, $company)->get(route('companies.select'))->assertOk()->assertInertia(fn(Assert $page) => $page
            ->where('companies.0.can_inspect_branches', true)->where('companies.0.obras.0.id', $branch->id)->where('companies.0.obras.0.can_select', false));
        $this->post(route('companies.set'), ['company_id' => $company->id, 'obra_id' => $branch->id])->assertForbidden();
        $this->assertDatabaseCount('obra_user', 0);
    }

    public function test_selector_reads_each_company_independently_of_the_current_tenant(): void
    {
        $company = $this->criarEmpresa('Empresa A'); $other = $this->criarEmpresa('Empresa B');
        $user = $this->criarUsuario($company); $user->companies()->attach($other);
        $first = Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial A']);
        $second = Obra::create(['company_id'=>$other->id,'nome_fantasia'=>'Filial B']);
        $hidden = Obra::create(['company_id'=>$other->id,'nome_fantasia'=>'Unidade restrita']);
        $user->obras()->attach([$first->id, $second->id]);
        $this->comContexto($user,$company)->get(route('companies.select'))->assertInertia(fn(Assert $page) => $page
            ->has('companies',2)->has('companies.0.obras',1)->has('companies.1.obras',1)
            ->where('companies.1.obras.0.id',$second->id)->where('companies.1.obras.0.can_select',true));
        $this->post(route('companies.set'),['company_id'=>$other->id,'obra_id'=>$second->id])->assertRedirect(route('dashboard'))->assertSessionHas('current_company_id',$other->id)->assertSessionHas('current_obra_id',$second->id);
        $this->post(route('companies.set'),['company_id'=>$company->id,'obra_id'=>$second->id])->assertSessionHasErrors('obra_id');
    }

    public function test_company_only_selection_clears_branch_and_old_intended_destination(): void
    {
        $company = $this->criarEmpresa(); $other = $this->criarEmpresa(); $user = $this->criarUsuario($company);
        $user->companies()->attach($other);
        $branch = Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial fictícia']);
        $user->obras()->attach($branch);
        $this->comContexto($user,$company)->withSession(['current_obra_id'=>$branch->id,'url.intended'=>'/admin/frota/veiculos/999'])
            ->post(route('companies.set'),['company_id'=>$other->id,'obra_id'=>null])->assertRedirect(route('dashboard'))
            ->assertSessionHas('current_company_id',$other->id)->assertSessionMissing('current_obra_id')->assertSessionMissing('url.intended');
        $this->get(route('companies.select'))->assertInertia(fn(Assert $page)=>$page->where('currentBranchId',null));
    }

    public function test_optional_branch_selector_and_context_cannot_keep_foreign_or_revoked_branch(): void
    {
        $company=$this->criarEmpresa(); $user=$this->criarUsuario($company);
        $branch=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial fictícia']);
        $user->obras()->attach($branch);
        $this->comContexto($user,$company)->get(route('obras.select'))->assertRedirect(route('companies.select'))->assertSessionMissing('current_obra_id');
        CompanyContext::set($company); ObraContext::set($branch);
        $this->assertSame($branch->id,ObraContext::current()->id);
        $user->obras()->detach($branch);
        $this->assertNull(ObraContext::current()); $this->assertNull(ObraContext::id());
        $this->post(route('obras.set'),['obra_id'=>null])->assertRedirect(route('dashboard'))->assertSessionMissing('current_obra_id');
    }

    public function test_filters_distinguish_company_only_records_and_reject_foreign_branch_ids(): void
    {
        $company=$this->criarEmpresa(); $user=$this->criarUsuario($company);
        $branch=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial fictícia']);
        $plain=$this->criarVeiculo($company,['obra_id'=>null]); $linked=$this->criarVeiculo($company,['obra_id'=>$branch->id]);
        foreach ([$plain,$linked] as $vehicle) VeiculoLocacao::create(['company_id'=>$company->id,'veiculo_id'=>$vehicle->id,'id_obraDestino'=>$vehicle->obra_id,'data_inicio'=>'2026-11-01']);
        foreach ([null,$branch->id] as $branchId) Funcionario::create(['company_id'=>$company->id,'nome'=>'Funcionário fictício','status'=>'Ativo','id_obra'=>$branchId]);
        foreach (['admin.frota.veiculos.index','admin.frota.locacoes.index','admin.funcionarios.index'] as $route) $this->concederPermissao($user,$company,$route,['list']);
        $this->comContexto($user,$company);
        foreach ([['admin.frota.veiculos.index','obra_id','veiculos'],['admin.frota.locacoes.index','id_obraDestino','veiculos'],['admin.funcionarios.index','filial_id','funcionarios']] as [$route,$key,$prop]) {
            $this->get(route($route,[$key=>'sem_filial']))->assertOk()->assertInertia(fn(Assert $page)=>$page->where($prop.'.total',1));
            $this->get(route($route))->assertOk()->assertInertia(fn(Assert $page)=>$page->where($prop.'.total',2));
        }
        $other=$this->criarEmpresa(); $foreign=Obra::withoutGlobalScopes()->create(['company_id'=>$other->id,'nome_fantasia'=>'Outra unidade']);
        $this->getJson(route('admin.frota.locacoes.index',['id_obraDestino'=>$foreign->id]))->assertUnprocessable()->assertJsonValidationErrors('id_obraDestino');
    }
}
