<?php

namespace Tests\Feature\Frota;

use App\Models\Frota\VeiculoLocacao;
use App\Services\Frota\MovementMapService;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

class MovimentacoesMapTest extends AdminFrotaTestCase
{
    private $company;
    private $user;
    private $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['frota_mapas.geocoder_url' => 'https://geocoder.test', 'frota_mapas.router_url' => 'https://router.test']);
        $this->company = $this->criarEmpresa();
        $this->user = $this->criarUsuario($this->company);
        $this->vehicle = $this->criarVeiculo($this->company);
        $this->concederPermissao($this->user, $this->company, 'admin.frota.locacoes.index', ['list', 'view', 'create', 'edit', 'delete']);
        $this->comContexto($this->user, $this->company);
    }

    private function address(int $number = 1): array
    {
        return ['logradouro' => 'Rua de Teste', 'numero' => (string)$number, 'complemento' => 'Imóvel fictício', 'cidade' => 'São Paulo', 'uf' => 'SP', 'latitude' => -23.55, 'longitude' => -46.63 + $number / 100];
    }

    private function payload(): array
    {
        return ['veiculo_id' => $this->vehicle->id, 'data_inicio' => '2026-11-01', 'data_fim' => '2026-11-02', 'origem_endereco' => $this->address(), 'destino_endereco' => $this->address(2)];
    }

    private function routeResponse(): array
    {
        return ['code' => 'Ok', 'routes' => [['distance' => 1800, 'duration' => 240, 'geometry' => ['type' => 'LineString', 'coordinates' => [[-46.62, -23.55], [-46.615, -23.552], [-46.61, -23.55]]]]]];
    }

    public function test_single_current_driver_is_saved_without_overwriting_historical_destination_driver(): void
    {
        $drivers = collect(range(1,3))->map(fn ($number) => \App\Models\Funcionario::create([
            'company_id'=>$this->company->id, 'nome'=>'Condutor fictício '.$number, 'status'=>'Ativo',
        ]));
        $this->postJson(route('admin.frota.locacoes.store'), $this->payload() + [
            'id_funcionario'=>$drivers[0]->id, 'id_funcionario_destino'=>$drivers[1]->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $record = VeiculoLocacao::firstOrFail();
        $this->assertEquals($drivers[0]->id, $record->id_funcionario);
        $this->assertNull($record->id_funcionario_destino);
        $record->update(['id_funcionario_destino'=>$drivers[1]->id]);
        $this->putJson(route('admin.frota.locacoes.update', $record), $this->payload() + [
            'id_funcionario'=>$drivers[2]->id, 'id_funcionario_destino'=>$drivers[0]->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals($drivers[2]->id, $record->fresh()->id_funcionario);
        $this->assertEquals($drivers[1]->id, $record->fresh()->id_funcionario_destino);
    }

    public function test_master_requires_branch_membership_and_can_operate_after_link_is_restored(): void
    {
        $this->user->update(['type' => 'super_admin']);
        $branch = \App\Models\Obra::create(['company_id' => $this->company->id, 'nome_fantasia' => 'Filial fictícia']);
        $record = VeiculoLocacao::create($this->payload() + ['company_id' => $this->company->id, 'id_obra' => $branch->id, 'id_obraDestino' => $branch->id]);
        $this->get(route('admin.frota.locacoes.edit', $record))->assertForbidden();
        $this->deleteJson(route('admin.frota.locacoes.destroy', $record))->assertForbidden();
        $this->user->obras()->attach($branch, ['role' => 'admin']);
        $this->get(route('admin.frota.locacoes.edit', $record))->assertOk()->assertInertia(fn(Assert $page) => $page->where('obras.0.id', $branch->id));
        $payload = $this->payload() + ['id_obra' => $branch->id, 'id_obraDestino' => $branch->id];
        $payload['data_prevista'] = '2026-11-02';
        $this->putJson(route('admin.frota.locacoes.update', $record), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-11-02', $record->fresh()->data_prevista->toDateString());
        $this->deleteJson(route('admin.frota.locacoes.destroy', $record))->assertRedirect();
        $this->assertSoftDeleted('veiculos_locacaos', ['id' => $record->id]);
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $otherCompany = $this->criarEmpresa();
        $foreign = \App\Models\Obra::withoutGlobalScopes()->create(['company_id' => $otherCompany->id, 'nome_fantasia' => 'Outra filial fictícia']);
        $payload['id_obraDestino'] = $foreign->id;
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('id_obraDestino');
        Http::assertNothingSent();
    }

    public function test_addresses_are_required_and_coordinates_must_be_valid_pairs(): void
    {
        $payload = $this->payload(); unset($payload['origem_endereco']);
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('origem_endereco');
        $payload = $this->payload(); $payload['destino_endereco']['latitude'] = 200;
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('destino_endereco.latitude');
        $payload = $this->payload(); unset($payload['destino_endereco']['longitude']);
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('destino_endereco.longitude');
        $this->assertDatabaseCount('veiculos_locacaos', 0);
        Http::assertNothingSent();
    }

    public function test_expired_route_preview_does_not_disappear_silently_on_save(): void
    {
        $this->postJson(route('admin.frota.locacoes.store'), $this->payload() + ['rota_calculada' => true])->assertJsonValidationErrors('rota');
        $this->assertDatabaseCount('veiculos_locacaos', 0);
        Http::assertNothingSent();
    }

    public function test_addresses_save_without_external_services_and_ignore_client_geometry(): void
    {
        $payload = $this->payload();
        foreach (['origem_endereco', 'destino_endereco'] as $field) unset($payload[$field]['latitude'], $payload[$field]['longitude']);
        $payload['rota'] = ['distance_m' => 1, 'geometry' => 'forged'];
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $record = VeiculoLocacao::firstOrFail();
        $this->assertSame('Rua de Teste', $record->origem_endereco['logradouro']);
        $this->assertSame('2', $record->destino_endereco['numero']);
        $this->assertSame('Imóvel fictício', $record->destino_endereco['complemento']);
        $this->assertNull($record->rota);
        Http::assertNothingSent();
    }

    public function test_real_road_geometry_is_cached_saved_and_invalidated_when_endpoints_change(): void
    {
        Http::fake(['https://router.test/*' => Http::response($this->routeResponse())]);
        $payload = $this->payload();
        $this->postJson(route('admin.frota.locacoes.mapas.rota'), $payload)->assertOk()->assertJsonPath('rota.distance_m', 1800);
        $this->postJson(route('admin.frota.locacoes.mapas.rota'), $payload)->assertOk();
        Http::assertSentCount(1);
        $this->postJson(route('admin.frota.locacoes.store'), $payload)->assertRedirect();
        $record = VeiculoLocacao::firstOrFail();
        $this->assertCount(3, $record->rota['geometry']['coordinates']);
        $this->assertSame(1800, $record->rota['distance_m']);
        $payload['destino_endereco'] = $this->address(3);
        $this->putJson(route('admin.frota.locacoes.update', $record), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($record->fresh()->rota);
        Http::assertSentCount(1);
    }

    public function test_history_remains_tenant_scoped_and_paginated_with_saved_addresses(): void
    {
        for ($i = 0; $i < 11; $i++) VeiculoLocacao::create($this->payload() + ['company_id' => $this->company->id]);
        $this->get(route('admin.frota.locacoes.show', $this->vehicle))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Frota/Locacoes/Show')->has('locacoes.data', 10)->where('locacoes.total', 11)->where('locacoes.data.0.origem_endereco.numero', '1'));
        $otherCompany = $this->criarEmpresa('Outra empresa'); $otherVehicle = $this->criarVeiculo($otherCompany);
        $this->get(route('admin.frota.locacoes.show', $otherVehicle))->assertNotFound();
        $this->postJson(route('admin.frota.locacoes.store'), array_replace($this->payload(), ['veiculo_id' => $otherVehicle->id]))->assertJsonValidationErrors('veiculo_id');
    }

    public function test_geocoder_is_explicit_cached_and_does_not_send_complement(): void
    {
        Http::fake(['https://geocoder.test/*' => Http::response([['lat' => '-23.55', 'lon' => '-46.62', 'display_name' => 'Rua de Teste, São Paulo']])]);
        $data = ['endereco' => $this->address()];
        $this->postJson(route('admin.frota.locacoes.mapas.endereco'), $data)->assertOk()->assertJsonCount(1, 'candidates');
        $this->postJson(route('admin.frota.locacoes.mapas.endereco'), $data)->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => !str_contains($request->url(), 'Im%C3%B3vel') && !str_contains($request['q'], 'fictício'));
        $this->postJson(route('admin.frota.locacoes.mapas.endereco'), ['endereco' => $this->address(2)])->assertStatus(429);
    }

    public function test_map_queries_require_module_permission(): void
    {
        $other = $this->criarUsuario($this->company);
        $this->comContexto($other, $this->company)->postJson(route('admin.frota.locacoes.mapas.rota'), $this->payload())->assertForbidden();
        Http::assertNothingSent();
        $this->assertDatabaseCount('veiculos_locacaos', 0);
    }

    public function test_read_only_map_queries_do_not_grant_permission_to_save(): void
    {
        Http::fake(['https://router.test/*' => Http::response($this->routeResponse())]);
        $reader = $this->criarUsuario($this->company);
        $reader->modulePermissions()->create([
            'company_id' => $this->company->id,
            'module_id' => $this->user->modulePermissions()->firstOrFail()->module_id,
            'can_list' => true, 'can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_delete' => false,
        ]);
        $this->comContexto($reader, $this->company)->postJson(route('admin.frota.locacoes.mapas.rota'), $this->payload())->assertOk();
        $this->postJson(route('admin.frota.locacoes.store'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('veiculos_locacaos', 0);
    }

    public function test_provider_failure_never_fabricates_a_straight_route_or_blocks_address_save(): void
    {
        Http::fake(['https://router.test/*' => Http::response([], 503)]);
        $this->postJson(route('admin.frota.locacoes.mapas.rota'), $this->payload())->assertStatus(503);
        $this->postJson(route('admin.frota.locacoes.store'), $this->payload())->assertRedirect();
        $this->assertNull(VeiculoLocacao::firstOrFail()->rota);
    }

    public function test_bad_provider_geometry_is_rejected_and_public_search_requires_confirmation(): void
    {
        $bad = $this->routeResponse(); $bad['routes'][0]['geometry']['coordinates'][0] = [999, -23];
        Http::fake(['https://router.test/*' => Http::response($bad)]);
        $this->postJson(route('admin.frota.locacoes.mapas.rota'), $this->payload())->assertJsonValidationErrors('rota');
        config(['frota_mapas.geocoder_url' => 'https://nominatim.openstreetmap.org']);
        $this->postJson(route('admin.frota.locacoes.mapas.endereco'), ['endereco' => $this->address()])->assertJsonValidationErrors('public_place');
        Http::assertSentCount(1);
    }
}
