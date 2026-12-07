<?php

namespace Tests\Feature;

use App\Models\{Obra, Funcionario};
use App\Models\Frota\{VeiculoLocacao, VeiculoDocLegal};
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Frota\AdminFrotaTestCase;

class ActiveOperationalContextTest extends AdminFrotaTestCase
{
    private function context(): array
    {
        $company=$this->criarEmpresa(); $user=$this->criarUsuario($company,'super_admin');
        $a=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial A']);
        $b=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial B']);
        $user->obras()->attach([$a->id,$b->id]);
        foreach(['dashboard','admin.frota.veiculos.index','admin.frota.locacoes.index','admin.funcionarios.index'] as $route) $this->concederPermissao($user,$company,$route,['list','view','create','edit','delete']);
        $first=$this->criarVeiculo($company,['obra_id'=>$a->id]); $second=$this->criarVeiculo($company,['obra_id'=>$b->id]);
        $plain=$this->criarVeiculo($company,['obra_id'=>null]);
        foreach([$a,$b] as $branch) Funcionario::create(['company_id'=>$company->id,'nome'=>'Funcionário fictício','status'=>'Ativo','id_obra'=>$branch->id]);
        $this->comContexto($user,$company)->withSession(['current_obra_id'=>$a->id]);
        return compact('company','user','a','b','first','second','plain');
    }

    public function test_branch_dashboard_and_lists_are_scoped_but_company_view_includes_all_branches(): void
    {
        $c=$this->context();
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn(Assert $page)=>$page->where('kpis.veiculos',1)->where('kpis.funcionarios',1));
        $this->get(route('admin.frota.veiculos.index'))->assertInertia(fn(Assert $page)=>$page->where('veiculos.total',1)->where('veiculos.data.0.id',$c['first']->id));
        $this->get(route('admin.funcionarios.index'))->assertInertia(fn(Assert $page)=>$page->where('funcionarios.total',1));
        $this->post(route('companies.set'),['company_id'=>$c['company']->id,'obra_id'=>null])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertInertia(fn(Assert $page)=>$page->where('kpis.veiculos',3)->where('kpis.funcionarios',2));
    }

    public function test_bound_crud_cannot_access_other_branch_and_new_records_inherit_active_branch(): void
    {
        $c=$this->context();
        $this->get(route('admin.frota.veiculos.show',$c['second']))->assertNotFound();
        $this->deleteJson(route('admin.frota.veiculos.destroy',$c['second']))->assertNotFound();
        $this->postJson(route('admin.frota.locacoes.store'),['veiculo_id'=>$c['first']->id,'data_inicio'=>'2026-11-30','origem_endereco'=>['logradouro'=>'Rua Fictícia','numero'=>'1','cidade'=>'Cidade','uf'=>'SP'],'destino_endereco'=>['logradouro'=>'Rua Fictícia','numero'=>'2','cidade'=>'Cidade','uf'=>'SP']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('veiculos_locacaos',['veiculo_id'=>$c['first']->id,'id_obraDestino'=>$c['a']->id]);
        $this->assertDatabaseHas('veiculos',['id'=>$c['second']->id,'deleted_at'=>null]);
    }

    public function test_context_switch_forces_browser_reload_and_stale_mutations_are_rejected(): void
    {
        $c=$this->context();
        $old=$c['user']->id.':'.$c['company']->id.':'.$c['a']->id;
        $this->withHeader('X-Inertia','true')->post(route('companies.set'),['company_id'=>$c['company']->id,'obra_id'=>$c['b']->id])->assertStatus(409)->assertHeader('X-Inertia-Location',route('dashboard'));
        $this->flushHeaders();
        $this->get(route('dashboard'))->assertInertia(fn(Assert $page) => $page->where('flash.context_changed.branch', 'Filial B'));
        $this->get(route('dashboard'))->assertInertia(fn(Assert $page) => $page->where('flash.context_changed', null));
        $this->withHeader('X-Operational-Context',$old)->deleteJson(route('admin.frota.veiculos.destroy',$c['second']))->assertStatus(409)->assertJsonPath('code','operational_context_changed');
        $this->assertDatabaseHas('veiculos',['id'=>$c['second']->id,'deleted_at'=>null]);
        $this->flushHeaders();
        foreach (['obras.set','obras.switch'] as $endpoint) {
            $this->withSession(['url.intended'=>'/admin/frota/veiculos'])->withHeader('X-Inertia','true')
                ->post(route($endpoint),['obra_id'=>$c['a']->id])
                ->assertStatus(409)->assertHeader('X-Inertia-Location',route('dashboard'))->assertSessionMissing('url.intended');
        }
    }

    public function test_reselecting_current_context_does_not_report_a_change(): void
    {
        $c=$this->context();
        $this->post(route('companies.set'), ['company_id'=>$c['company']->id, 'obra_id'=>$c['a']->id])
            ->assertRedirect(route('dashboard'))->assertSessionMissing('context_changed');
    }

    public function test_vehicle_child_documents_and_movement_destination_follow_branch_context(): void
    {
        $c=$this->context();
        $first=VeiculoDocLegal::create(['company_id'=>$c['company']->id,'id_veiculo'=>$c['first']->id,'titulo'=>'Documento A','data_validade'=>'2026-12-01']);
        VeiculoDocLegal::create(['company_id'=>$c['company']->id,'id_veiculo'=>$c['second']->id,'titulo'=>'Documento B','data_validade'=>'2026-12-01']);
        VeiculoLocacao::create(['company_id'=>$c['company']->id,'veiculo_id'=>$c['first']->id,'id_obra'=>$c['b']->id,'id_obraDestino'=>$c['a']->id,'data_inicio'=>'2026-11-01']);
        $this->get(route('dashboard'))->assertInertia(fn(Assert $page)=>$page->has('vencimentos',1)->where('vencimentos.0.veiculo_id',$c['first']->id));
        $this->get(route('admin.frota.locacoes.show',$c['first']))->assertInertia(fn(Assert $page)=>$page->where('locacoes.total',1));
    }

    public function test_own_branch_vehicle_crud_and_forged_branch_are_checked(): void
    {
        $c=$this->context();
        $this->postJson(route('admin.frota.veiculos.store'),['prefixo'=>'CTX-01','placa'=>'CTX1A23'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('veiculos',['prefixo'=>'CTX-01','company_id'=>$c['company']->id,'obra_id'=>$c['a']->id]);
        $this->putJson(route('admin.frota.veiculos.update',$c['first']),['prefixo'=>'ATUALIZADO','obra_id'=>$c['a']->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->putJson(route('admin.frota.veiculos.update',$c['first']),['prefixo'=>'NEGADO','obra_id'=>$c['b']->id])->assertUnprocessable();
        $this->assertSame('ATUALIZADO',$c['first']->fresh()->prefixo);
        $this->deleteJson(route('admin.frota.veiculos.destroy',$c['first']))->assertRedirect();
        $this->assertSoftDeleted('veiculos',['id'=>$c['first']->id]);
    }

    public function test_even_unscoped_model_writes_are_guarded_and_mobile_context_contains_branch(): void
    {
        $c=$this->context();
        \Illuminate\Support\Facades\Route::post('/_test/unsafe-context',function () use ($c) {
            \App\Models\Frota\Veiculo::withoutGlobalScopes()->findOrFail($c['second']->id)->delete();
        })->middleware(['web','auth','company']);
        $this->postJson('/_test/unsafe-context')->assertUnprocessable();
        $this->assertDatabaseHas('veiculos',['id'=>$c['second']->id,'deleted_at'=>null]);
        $this->getJson('/api/mobile/permissions')->assertHeader('X-Mobile-Context',$c['user']->id.':'.$c['company']->id.':'.$c['a']->id);
        $this->withHeader('X-Mobile-Context',$c['user']->id.':'.$c['company']->id)->getJson('/api/mobile/permissions')->assertStatus(409);
    }

    public function test_cross_branch_movement_is_visible_by_destination_without_exposing_other_vehicle_crud(): void
    {
        $c=$this->context();
        VeiculoLocacao::create(['company_id'=>$c['company']->id,'veiculo_id'=>$c['second']->id,'id_obra'=>$c['b']->id,'id_obraDestino'=>$c['a']->id,'data_inicio'=>'2026-11-01']);
        $this->get(route('admin.frota.locacoes.index'))->assertInertia(fn(Assert $page)=>$page->where('veiculos.total',1)->where('veiculos.data.0.id',$c['second']->id));
        $this->get(route('admin.frota.locacoes.show',$c['second']))->assertOk()->assertInertia(fn(Assert $page)=>$page->where('locacoes.total',1));
        $this->get(route('admin.frota.veiculos.show',$c['second']))->assertNotFound();
    }

    public function test_stock_report_raw_query_is_limited_to_active_branch(): void
    {
        $c=$this->context();
        $product=\App\Models\Estoque\Produto::create(['sku'=>'CTX-STOCK','nome'=>'Produto fictício','unidade'=>'UN','ativo'=>true]);
        foreach ([[$c['a'],2],[$c['b'],100]] as [$branch,$quantity]) \App\Models\Estoque\Saldo::create(['company_id'=>$c['company']->id,'obra_id'=>$branch->id,'produto_id'=>$product->id,'quantidade'=>$quantity,'valor_medio'=>10]);
        $this->concederPermissao($c['user'],$c['company'],'admin.estoque.relatorios.hub',['view']);
        $this->get(route('admin.estoque.relatorios.valor-estoque'))->assertOk()->assertInertia(fn(Assert $page)=>$page->where('totais.valor_total',20)->has('linhas',1));
    }

    public function test_revoked_branch_requires_new_context_selection_and_pneus_inherit_active_branch(): void
    {
        $c=$this->context();
        $this->concederPermissao($c['user'],$c['company'],'admin.frota.pneus.index',['create','list']);
        $this->postJson(route('admin.frota.pneus.store'),['numero_fogo'=>'CTX-TIRE','situacao'=>'estoque'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pneus',['numero_fogo'=>'CTX-TIRE','company_id'=>$c['company']->id,'obra_id'=>$c['a']->id]);
        $c['user']->obras()->detach($c['a']->id);
        $this->get(route('dashboard'))->assertForbidden()->assertSessionMissing('current_obra_id');
    }
}
