<?php

namespace Tests\Feature\Frota;

use App\Models\{Funcionario, Module, User};
use App\Models\Frota\{Romaneio, RomaneioVersao, VeiculoLocacao};
use App\Services\Frota\RomaneioOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class RomaneioWorkflowTest extends AdminFrotaTestCase
{
    private $company; private $creator; private $approver; private $driver; private $movement;
    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->criarEmpresa();
        $this->creator = $this->criarUsuario($this->company, 'admin');
        $this->approver = $this->criarUsuario($this->company, 'manager');
        $this->driver = $this->criarUsuario($this->company, 'motorista');
        $employee = Funcionario::create(['company_id' => $this->company->id, 'nome' => 'Motorista Fictício']);
        $this->driver->funcionario()->attach($employee, ['company_id' => $this->company->id]);
        $vehicle = $this->criarVeiculo($this->company);
        $address = ['logradouro' => 'Rua Fictícia', 'numero' => '1', 'cidade' => 'Cidade Exemplo', 'uf' => 'SP'];
        $this->movement = VeiculoLocacao::create(['company_id' => $this->company->id, 'veiculo_id' => $vehicle->id, 'id_funcionario_destino' => $employee->id, 'data_inicio' => '2026-11-29', 'origem_endereco' => $address, 'destino_endereco' => array_replace($address, ['numero' => '2'])]);
        $this->grant($this->creator, 'romaneios');
        $this->grant($this->approver, 'romaneios-aprovacoes');
        $this->grant($this->driver, 'romaneios-recebimentos');
    }
    private function grant(User $user, string $slug): void
    {
        $user->modulePermissions()->create(['company_id' => $this->company->id, 'module_id' => Module::where('slug', 'frota.'.$slug)->firstOrFail()->id, 'can_list' => true, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true]);
    }
    private function payload(): array
    {
        return ['movimentacao_id' => $this->movement->id, 'motorista_user_id' => $this->driver->id, 'destinatario' => 'Destinatário Fictício', 'referencia' => 'Carga de teste', 'itens' => [['descricao' => 'Caixa fictícia', 'quantidade' => '1.250', 'unidade' => 'CX', 'volumes' => 2, 'peso_kg' => '3.125'], ['descricao' => 'Volume fictício', 'quantidade' => '0.500', 'unidade' => 'KG', 'volumes' => 1, 'peso_kg' => '0.875']]];
    }

    public function test_current_driver_takes_precedence_over_historical_destination_for_romaneio(): void
    {
        $current = $this->criarUsuario($this->company, 'motorista');
        $employee = Funcionario::create(['company_id'=>$this->company->id, 'nome'=>'Condutor atual fictício']);
        $current->funcionario()->attach($employee, ['company_id'=>$this->company->id]);
        $this->movement->update(['id_funcionario'=>$employee->id]);
        $this->comContexto($this->creator, $this->company);
        $access = app(\App\Services\Frota\RomaneioAccess::class);
        $this->assertFalse((bool) $access->driver($this->driver, $this->movement));
        $this->assertTrue($access->driver($current, $this->movement));
        $input = array_replace($this->payload(), ['motorista_user_id'=>$current->id]);
        $payload = app(\App\Services\Frota\RomaneioPayload::class)->make($input);
        $this->assertEquals($employee->id, $payload['funcionario_id']);
    }
    private function draft(): Romaneio
    {
        $this->comContexto($this->creator, $this->company)->postJson(route('admin.frota.romaneios.store'), $this->payload())->assertRedirect();
        return Romaneio::latest('id')->firstOrFail();
    }
    private function submit(Romaneio $root): Romaneio
    {
        $this->comContexto($this->creator, $this->company)->postJson(route('admin.frota.romaneios.action', [$root, 'submeter']), ['lock_version' => $root->fresh()->lock_version])->assertRedirect();
        return $root->fresh();
    }
    private function approvalData(Romaneio $root): array
    {
        $v = $root->versoes()->firstOrFail();
        return ['lock_version' => $root->fresh()->lock_version, 'version_id' => $v->id, 'version_hash' => $v->hash];
    }
    private function approved(): Romaneio
    {
        $root = $this->submit($this->draft());
        $this->comContexto($this->approver, $this->company)->postJson(route('admin.frota.romaneios-aprovacoes.action', [$root, 'aprovar']), $this->approvalData($root))->assertRedirect();
        return $root->fresh();
    }
    private function delivered(): RomaneioVersao
    {
        $root = $this->approved();
        $this->assertSame(1, app(RomaneioOutbox::class)->process()['delivered']);
        return $root->versoes()->firstOrFail();
    }

    public function test_sla_alerts_are_deduplicated_and_filters_preserve_company_scope(): void
    {
        $root = $this->submit($this->draft());
        DB::table('romaneios')->where('id', $root->id)->update(['updated_at' => now()->subHours(5)]);
        $this->artisan('romaneios:alertar-pendencias')->assertSuccessful();
        $this->artisan('romaneios:alertar-pendencias')->assertSuccessful();
        $this->assertSame(1, DB::table('romaneio_eventos')->where('tipo', 'sla_aprovacao')->count());
        $this->get(route('admin.frota.romaneios.index', ['veiculo_id' => $this->movement->veiculo_id, 'motorista_id' => $this->driver->id]))->assertOk()->assertInertia(fn(Assert $page) => $page->where('records.total', 1)->where('alerts', 1));
        $this->get(route('admin.frota.romaneios.index', ['veiculo_id' => 999999]))->assertOk()->assertInertia(fn(Assert $page) => $page->where('records.total', 0));
    }

    public function test_changed_movement_invalidates_pending_delivery(): void
    {
        $root = $this->approved();
        $this->movement->update(['destino_endereco' => array_replace($this->movement->destino_endereco, ['numero' => '999'])]);
        $this->assertSame(1, app(RomaneioOutbox::class)->process()['obsolete']);
        $this->assertDatabaseCount('romaneio_destinatarios', 0);
        $this->assertDatabaseHas('romaneio_outbox', ['romaneio_id' => $root->id, 'status' => 'obsolete']);
    }

    public function test_outbox_failure_rolls_back_delivery_and_stops_after_eight_attempts(): void
    {
        $root = $this->approved();
        $this->mock(\App\Services\Frota\RomaneioWorkflow::class, function ($mock) {
            $mock->shouldReceive('event')->andThrow(new \RuntimeException('Falha simulada de persistência'));
        });
        $this->assertSame(1, app(RomaneioOutbox::class)->process()['failed']);
        $this->assertSame('aprovado', $root->fresh()->status);
        $this->assertDatabaseCount('romaneio_destinatarios', 0);
        $this->assertDatabaseHas('romaneio_outbox', ['romaneio_id' => $root->id, 'status' => 'pending', 'attempts' => 1]);
        DB::table('romaneio_outbox')->where('romaneio_id', $root->id)->update(['attempts' => 7, 'next_attempt_at' => now()]);
        $this->assertSame(1, app(RomaneioOutbox::class)->process()['failed']);
        $this->assertDatabaseHas('romaneio_outbox', ['romaneio_id' => $root->id, 'status' => 'failed', 'attempts' => 8]);
        $this->assertSame(0, app(RomaneioOutbox::class)->process()['failed']);
    }

    public function test_pdf_is_protected_and_execution_can_be_completed_after_receipt(): void
    {
        $version = $this->delivered();
        $this->comContexto($this->driver, $this->company)->get(route('mobile.romaneios.pdf', $version))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseCount('romaneio_recebimentos', 0);
        $this->postJson(route('mobile.api.romaneios.receive', $version), ['client_uuid' => (string)Str::uuid(), 'hash' => str_repeat('0', 64), 'acknowledged' => true])->assertStatus(409);
        $this->postJson(route('mobile.api.romaneios.receive', $version), ['client_uuid' => (string)Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true])->assertOk();
        foreach (['iniciar', 'conferir', 'concluir'] as $action) {
            $this->postJson(route('mobile.api.romaneios.action', [$version, $action]), ['client_uuid' => (string)Str::uuid(), 'motivo' => 'Carga fictícia conferida'])->assertOk();
        }
        $this->assertSame('concluido', $version->romaneio->fresh()->status);
    }

    public function test_draft_totals_are_exact_and_submission_snapshot_is_immutable(): void
    {
        $root = $this->draft();
        $this->assertSame('4.000', $root->rascunho['peso_total_kg']); $this->assertSame(3, $root->rascunho['volumes_total']);
        $root = $this->submit($root); $version = $root->versoes()->firstOrFail();
        $this->assertSame(\App\Services\Frota\RomaneioSnapshot::hash($version->snapshot), $version->hash);
        $this->assertSame($version->hash, \App\Services\Frota\RomaneioSnapshot::hash(array_reverse($version->snapshot, true)));
        $this->postJson(route('admin.frota.romaneios.action', [$root, 'salvar']), $this->payload() + ['lock_version' => $root->lock_version])->assertStatus(409);
        $this->expectException(\LogicException::class); $version->update(['hash' => str_repeat('0', 64)]);
    }
    public function test_self_approval_and_unreviewed_version_are_denied(): void
    {
        $this->grant($this->creator, 'romaneios-aprovacoes');
        $root = $this->submit($this->draft());
        $this->comContexto($this->creator, $this->company)->postJson(route('admin.frota.romaneios-aprovacoes.action', [$root, 'aprovar']), $this->approvalData($root))->assertForbidden();
        $data = $this->approvalData($root); $data['version_hash'] = str_repeat('0', 64);
        $this->comContexto($this->approver, $this->company)->postJson(route('admin.frota.romaneios-aprovacoes.action', [$root, 'aprovar']), $data)->assertStatus(409);
        $this->assertDatabaseCount('romaneio_aprovacoes', 0); $this->assertDatabaseCount('romaneio_outbox', 0);
    }
    public function test_approval_is_atomic_and_outbox_delivery_is_deduplicated(): void
    {
        $root = $this->approved();
        $this->assertSame('aprovado', $root->status); $this->assertDatabaseCount('romaneio_destinatarios', 0);
        $this->postJson(route('admin.frota.romaneios-aprovacoes.action', [$root, 'aprovar']), ['lock_version' => $root->lock_version - 1])->assertStatus(409);
        $this->assertSame(1, app(RomaneioOutbox::class)->process()['delivered']);
        app(RomaneioOutbox::class)->process();
        $this->assertDatabaseCount('romaneio_aprovacoes', 1); $this->assertDatabaseCount('romaneio_outbox', 1); $this->assertDatabaseCount('romaneio_destinatarios', 1);
        $this->assertSame('disponibilizado', $root->fresh()->status);
    }
    public function test_only_recipient_can_confirm_and_retry_returns_the_same_receipt(): void
    {
        $version = $this->delivered();
        $data = ['client_uuid' => (string) Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true, 'user_id' => $this->creator->id];
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.receive', $version), $data)->assertOk()->assertJsonPath('data.id', $data['client_uuid']);
        $this->postJson(route('mobile.api.romaneios.receive', $version), $data)->assertOk();
        $this->assertDatabaseCount('romaneio_recebimentos', 1);
        $this->assertDatabaseHas('romaneio_recebimentos', ['user_id' => $this->driver->id]);
        $this->assertSame('recebido', $version->romaneio->fresh()->status);
        $other = $this->criarUsuario($this->company, 'motorista'); $this->grant($other, 'romaneios-recebimentos');
        $this->comContexto($other, $this->company)->postJson(route('mobile.api.romaneios.receive', $version), $data)->assertNotFound();
    }
    public function test_viewing_does_not_confirm_receipt_and_execution_requires_server_receipt(): void
    {
        $version = $this->delivered();
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.viewed', $version), ['client_uuid' => (string)Str::uuid()])->assertOk();
        $this->assertDatabaseCount('romaneio_recebimentos', 0); $this->assertSame('disponibilizado', $version->romaneio->fresh()->status);
        $this->postJson(route('mobile.api.romaneios.action', [$version, 'iniciar']), ['client_uuid' => (string)Str::uuid()])->assertStatus(409);
    }
    public function test_revisions_and_cancellation_reject_stale_offline_confirmations(): void
    {
        $version = $this->delivered(); $root = $version->romaneio;
        $this->comContexto($this->creator, $this->company)->postJson(route('admin.frota.romaneios.action', [$root, 'revisar']), ['lock_version' => $root->lock_version])->assertRedirect();
        $root = $this->submit($root);
        $this->assertSame(2, $root->current_version); $this->assertDatabaseCount('romaneio_versoes', 2);
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.receive', $version), ['client_uuid' => (string)Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true])->assertStatus(409);
        $this->assertDatabaseCount('romaneio_recebimentos', 0);
        $this->comContexto($this->creator, $this->company)->postJson(route('admin.frota.romaneios.cancel', $root), ['lock_version' => $root->lock_version, 'motivo' => 'Operação fictícia cancelada'])->assertRedirect();
        $this->assertSame('cancelado', $root->fresh()->status);
    }
    public function test_driver_change_rejects_receipt_and_cross_company_isolation_is_preserved(): void
    {
        $version = $this->delivered();
        $this->movement->update(['id_funcionario_destino' => null]);
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.receive', $version), ['client_uuid' => (string)Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true])->assertStatus(409);
        $otherCompany = $this->criarEmpresa('Outra empresa'); $other = $this->criarUsuario($otherCompany);
        $this->comContexto($other, $otherCompany)->getJson(route('admin.frota.romaneios.show', $version->romaneio_id))->assertNotFound();
        $this->assertDatabaseCount('romaneio_recebimentos', 0);
    }
    public function test_manager_and_approver_views_render_without_granting_new_users_automatic_access(): void
    {
        $root = $this->draft();
        $this->get(route('admin.frota.romaneios.index'))->assertOk()->assertInertia(fn(Assert $page) => $page->component('Admin/Frota/Romaneios/Index')->where('records.total', 1));
        $this->get(route('admin.frota.romaneios.show', $root))->assertOk()->assertInertia(fn(Assert $page) => $page->component('Admin/Frota/Romaneios/Show'));
        $this->comContexto($this->approver, $this->company)->get(route('admin.frota.romaneios-aprovacoes.show', $root))->assertOk();
        $this->get(route('admin.frota.romaneios.create'))->assertForbidden();
    }
    public function test_manager_sees_who_accepted_and_when_with_timezone(): void
    {
        $version = $this->delivered();
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.viewed', $version), ['client_uuid' => (string)Str::uuid()])->assertOk();
        $this->postJson(route('mobile.api.romaneios.receive', $version), ['client_uuid' => (string)Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true])->assertOk();
        $comFuso = fn ($valor) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', (string) $valor);
        $this->comContexto($this->creator, $this->company)->get(route('admin.frota.romaneios.show', $version->romaneio_id))->assertOk()
            ->assertInertia(fn(Assert $page) => $page->component('Admin/Frota/Romaneios/Show')
                ->where('pessoas.'.$this->driver->id, $this->driver->name)
                ->where('delivery.0.disponibilizado_em', $comFuso)
                ->where('delivery.0.visualizado_em', $comFuso)
                ->where('record.status', 'recebido'));
    }
    public function test_receipt_actions_are_idempotent_and_cancelled_document_cannot_be_executed(): void
    {
        $version = $this->delivered();
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.receive', $version), ['client_uuid' => (string)Str::uuid(), 'hash' => $version->hash, 'acknowledged' => true])->assertOk();
        $uuid = (string)Str::uuid();
        $this->postJson(route('mobile.api.romaneios.action', [$version, 'iniciar']), ['client_uuid' => $uuid])->assertOk();
        $this->postJson(route('mobile.api.romaneios.action', [$version, 'iniciar']), ['client_uuid' => $uuid])->assertOk();
        $this->assertSame(1, DB::table('romaneio_eventos')->where('tipo', 'iniciar')->count());
        $root = $version->romaneio->fresh();
        $this->comContexto($this->creator, $this->company)->postJson(route('admin.frota.romaneios.cancel', $root), ['lock_version' => $root->lock_version, 'motivo' => 'Cancelado no teste'])->assertRedirect();
        $this->comContexto($this->driver, $this->company)->postJson(route('mobile.api.romaneios.action', [$version, 'concluir']), ['client_uuid' => (string)Str::uuid()])->assertStatus(409);
    }
}
