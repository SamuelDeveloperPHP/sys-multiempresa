<?php

namespace Tests\Feature\Admin;

use App\Models\{Obra, User};
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Frota\AdminFrotaTestCase;

class UserBranchAccessTest extends AdminFrotaTestCase
{
    private function payload(User $user, array $companies, array $branches): array
    {
        return ['name'=>$user->name,'email'=>$user->email,'type'=>$user->type,'is_active'=>true,'companies'=>$companies,'branches'=>$branches];
    }

    public function test_master_can_create_user_with_companies_and_explicit_branches(): void
    {
        $company=$this->criarEmpresa('Empresa A'); $other=$this->criarEmpresa('Empresa B');
        $actor=$this->criarUsuario($company,'super_admin');
        $first=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial A']);
        $second=Obra::create(['company_id'=>$other->id,'nome_fantasia'=>'Filial B']);
        $this->concederPermissao($actor,$company,'admin.users.index',['create','edit']);
        $this->comContexto($actor,$company)->get(route('admin.users.create'))->assertInertia(fn(Assert $page)=>$page->has('branchOptions',2)->where('branchOptions.1.company_id',$other->id)->where('branchOptions.1.can_assign',true));
        $this->post(route('admin.users.store'),['name'=>'Usuário fictício','email'=>'branch@example.test','type'=>'user','is_active'=>true,'password'=>'Teste@578','password_confirmation'=>'Teste@578','companies'=>[$company->id,$other->id],'branches'=>[$first->id,$second->id]])->assertRedirect()->assertSessionHasNoErrors();
        $target=User::whereEmail('branch@example.test')->firstOrFail();
        $this->assertSame(2,$target->obras()->withoutGlobalScopes()->count());
        $this->get(route('admin.users.edit',$target))->assertInertia(fn(Assert $page)=>$page->has('selectedBranches',2));
        $this->assertDatabaseHas('audit_logs',['action'=>'user_branch_access_updated','model_id'=>$target->id]);
    }

    public function test_global_update_revokes_removed_company_branches_and_preserves_company_and_branch_roles(): void
    {
        $company=$this->criarEmpresa(); $other=$this->criarEmpresa();
        $actor=$this->criarUsuario($company,'super_admin'); $target=$this->criarUsuario($company,'user'); $target->companies()->attach($other,['role'=>'member']);
        $first=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial A']);
        $second=Obra::create(['company_id'=>$other->id,'nome_fantasia'=>'Filial B']);
        $target->obras()->attach($first,['role'=>'admin']); $target->obras()->attach($second,['role'=>'member']);
        $target->companies()->updateExistingPivot($company->id,['role'=>'owner']);
        $this->concederPermissao($actor,$company,'admin.users.index',['edit']);
        $this->comContexto($actor,$company)->put(route('admin.users.update',$target),$this->payload($target,[$company->id],[$first->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$first->id],$target->obras()->withoutGlobalScopes()->pluck('obras.id')->all());
        $this->assertSame('admin',$target->obras()->first()->pivot->role);
        $this->assertSame('owner',$target->companies()->first()->pivot->role);
        $this->put(route('admin.users.update',$target),$this->payload($target,[$company->id],[]))->assertSessionHasNoErrors();
        $this->assertSame(0,$target->obras()->withoutGlobalScopes()->count());
    }

    public function test_invalid_branch_company_combination_rolls_back_account_changes(): void
    {
        $company=$this->criarEmpresa(); $other=$this->criarEmpresa();
        $actor=$this->criarUsuario($company,'super_admin'); $target=$this->criarUsuario($company,'user');
        $foreign=Obra::create(['company_id'=>$other->id,'nome_fantasia'=>'Filial externa']);
        $this->concederPermissao($actor,$company,'admin.users.index',['edit']);
        $data=$this->payload($target,[$company->id],[$foreign->id]); $data['name']='Alteração inválida';
        $this->comContexto($actor,$company)->put(route('admin.users.update',$target),$data)->assertSessionHasErrors('branches');
        $this->assertNotSame('Alteração inválida',$target->fresh()->name);
        $this->assertSame(0,$target->obras()->withoutGlobalScopes()->count());
        $data['branches']=[$foreign->id,$foreign->id];
        $this->put(route('admin.users.update',$target),$data)->assertSessionHasErrors('branches.0');
    }

    public function test_local_admin_delegates_only_owned_branches_and_preserves_foreign_links(): void
    {
        $company=$this->criarEmpresa(); $other=$this->criarEmpresa();
        $actor=$this->criarUsuario($company,'admin'); $target=$this->criarUsuario($company,'user'); $target->companies()->attach($other);
        $own=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial permitida']);
        $restricted=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial restrita']);
        $foreign=Obra::create(['company_id'=>$other->id,'nome_fantasia'=>'Outra empresa']);
        $actor->obras()->attach($own); $target->obras()->attach($foreign,['role'=>'admin']);
        $this->concederPermissao($actor,$company,'admin.users.index',['edit']);
        $this->comContexto($actor,$company)->get(route('admin.users.edit',$target))->assertInertia(fn(Assert $page)=>$page->has('companies',1)->has('branchOptions',2)->where('branchOptions',fn($rows)=>!collect($rows)->firstWhere('id',$restricted->id)['can_assign']));
        $this->put(route('admin.users.update',$target),$this->payload($target,[$company->id],[$restricted->id]))->assertForbidden();
        $this->put(route('admin.users.update',$target),$this->payload($target,[$company->id],[$own->id]))->assertSessionHasNoErrors();
        $this->assertSame(2,$target->obras()->withoutGlobalScopes()->count());
        $this->put(route('admin.users.update',$target),$this->payload($target,[$company->id],[]))->assertSessionHasNoErrors();
        $this->assertSame([$foreign->id],$target->obras()->withoutGlobalScopes()->pluck('obras.id')->all());
    }

    public function test_older_client_omitting_branch_field_preserves_links_until_company_is_removed(): void
    {
        $company=$this->criarEmpresa(); $actor=$this->criarUsuario($company,'super_admin'); $target=$this->criarUsuario($company,'user');
        $branch=Obra::create(['company_id'=>$company->id,'nome_fantasia'=>'Filial existente']); $target->obras()->attach($branch);
        $this->concederPermissao($actor,$company,'admin.users.index',['edit']);
        $data=$this->payload($target,[$company->id],[]); unset($data['branches']);
        $this->comContexto($actor,$company)->put(route('admin.users.update',$target),$data)->assertSessionHasNoErrors();
        $this->assertSame(1,$target->obras()->withoutGlobalScopes()->count());
        $data['companies']=[];
        $this->put(route('admin.users.update',$target),$data)->assertSessionHasNoErrors();
        $this->assertSame(0,$target->obras()->withoutGlobalScopes()->count());
    }
}
