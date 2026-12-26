<?php

namespace Tests\Feature\Frota;

use App\Http\Controllers\Admin\Frota\Defeito3DController;
use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\VeiculoManutencao;
use Inertia\Testing\AssertableInertia as Assert;
use App\Models\Module;
use App\Models\ModulePermission;
use App\Models\Obra;
use App\Models\User;
use App\Services\Frota\BibliotecaModelos3D;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Feature\Isolamento\IsolamentoTestCase;

/**
 * Módulo Defeitos 3D: biblioteca de modelos (padrão + próprios de cada empresa),
 * nomes das peças por empresa e defeitos apontados no modelo do veículo.
 */
class Defeitos3DTest extends IsolamentoTestCase
{
    public function test_cada_empresa_ve_a_biblioteca_padrao_e_os_seus_modelos(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index');
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');

        $padrao = $this->modelo('Caminhão padrão', null);
        $daA = $this->modelo('Caminhão da A', $empresaA->id);
        $daB = $this->modelo('Caminhão da B', $empresaB->id);

        $lista = collect($this->comContexto($usuarioA, $empresaA)->getJson('/admin/frota/modelos-3d')
            ->assertOk()->json('modelos'))->keyBy('nome');

        $this->assertEqualsCanonicalizing(['Caminhão padrão', 'Caminhão da A'], $lista->keys()->all());
        $this->assertTrue($lista['Caminhão padrão']['padrao']);
        $this->assertFalse($lista['Caminhão padrão']['proprio']);
        $this->assertTrue($lista['Caminhão da A']['proprio']);
        $this->assertArrayNotHasKey('arquivo', $lista['Caminhão da A'], 'O caminho do arquivo no servidor não deve sair na resposta.');

        foreach ([$padrao, $daA] as $modelo) {
            $resposta = $this->comContexto($usuarioA, $empresaA)->get($modelo->urlArquivo());
            $resposta->assertOk()->assertHeader('Content-Type', 'model/gltf-binary');
            $this->assertSame(Storage::disk('local')->get($modelo->arquivo), $resposta->streamedContent());
        }

        $this->comContexto($usuarioA, $empresaA)->get("/admin/frota/defeitos-3d/modelos/{$daB->id}/arquivo")->assertNotFound();
        $this->comContexto($usuarioA, $empresaA)->getJson("/admin/frota/defeitos-3d/modelos/{$daB->id}/pecas")->assertNotFound();
    }

    public function test_modelo_enviado_pela_empresa_fica_na_pasta_dela(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index');

        $arquivo = UploadedFile::fake()->createWithContent('caminhao.glb', $this->glb(['Cabine', 'Chassi']));
        $id = $this->comContexto($usuarioA, $empresaA)
            ->post('/admin/frota/modelos-3d', ['nome' => 'Meu caminhão', 'arquivo' => $arquivo], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('modelo.proprio', true)
            ->json('modelo.id');

        $modelo = Modelo3D::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame($empresaA->id, $modelo->company_id);
        $this->assertStringStartsWith("empresas/{$empresaA->id}/frota/3d/", $modelo->arquivo);
        Storage::disk('local')->assertExists($modelo->arquivo);
        $this->assertSame(['Cabine', 'Chassi'], $modelo->pecas()->withoutGlobalScopes()->orderBy('id')->pluck('parte_nome')->all());

        $falso = UploadedFile::fake()->createWithContent('falso.glb', 'isto não é um modelo 3D');
        $this->comContexto($usuarioA, $empresaA)
            ->post('/admin/frota/modelos-3d', ['nome' => 'Falso', 'arquivo' => $falso], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('arquivo');
        $this->assertSame(1, Modelo3D::withoutGlobalScopes()->count());
    }

    public function test_nome_proprio_de_peca_vale_so_para_a_empresa_que_trocou(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $usuarioB = $this->criarUsuario($empresaB);
        foreach ([[$usuarioA, $empresaA], [$usuarioB, $empresaB]] as [$usuario, $empresa]) {
            $this->liberar($usuario, $empresa, 'admin.frota.modelos-3d.index');
            $this->liberar($usuario, $empresa, 'admin.frota.defeitos-3d.index');
        }
        $padrao = $this->modelo('Caminhão padrão', null, ['Cabine', 'Para-choque_dianteiro']);
        $daB = $this->modelo('Caminhão da B', $empresaB->id);

        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/modelos-3d/{$padrao->id}/pecas", ['pecas' => [
                ['parte_nome' => 'Cabine', 'rotulo' => 'Cabine do motorista', 'componente' => 'Carroceria'],
            ]])
            ->assertOk()
            ->assertJsonPath('pecas.Cabine.rotulo', 'Cabine do motorista')
            ->assertJsonPath('pecas.Cabine.proprio', true)
            ->assertJsonPath('pecas.Para-choque_dianteiro.rotulo', 'Para-choque dianteiro');

        // A empresa B continua com o nome padrão, e o nome padrão não mudou.
        $this->comContexto($usuarioB, $empresaB)
            ->getJson("/admin/frota/defeitos-3d/modelos/{$padrao->id}/pecas")
            ->assertOk()
            ->assertJsonPath('pecas.Cabine.rotulo', 'Cabine')
            ->assertJsonPath('pecas.Cabine.proprio', false);
        $this->assertDatabaseHas('frota_modelo_3d_pecas', [
            'modelo_3d_id' => $padrao->id, 'company_id' => null, 'parte_nome' => 'Cabine', 'rotulo' => 'Cabine',
        ]);

        // Peça que não existe no modelo, e modelo de outra empresa.
        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/modelos-3d/{$padrao->id}/pecas", ['pecas' => [['parte_nome' => 'Asa', 'rotulo' => 'Asa']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pecas');
        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/modelos-3d/{$daB->id}/pecas", ['pecas' => [['parte_nome' => 'Cabine', 'rotulo' => 'Invadido']]])
            ->assertNotFound();
        $this->assertDatabaseMissing('frota_modelo_3d_pecas', ['rotulo' => 'Invadido']);
    }

    public function test_empresa_so_exclui_os_proprios_modelos(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index');
        $padrao = $this->modelo('Caminhão padrão', null);
        $daA = $this->modelo('Caminhão da A', $empresaA->id);
        $daB = $this->modelo('Caminhão da B', $empresaB->id);
        $veiculoA = $this->criarVeiculo($empresaA, ['modelo_3d_id' => $daA->id]);

        $this->comContexto($usuarioA, $empresaA)->deleteJson("/admin/frota/modelos-3d/{$padrao->id}")->assertForbidden();
        $this->comContexto($usuarioA, $empresaA)->deleteJson("/admin/frota/modelos-3d/{$daB->id}")->assertNotFound();
        $this->comContexto($usuarioA, $empresaA)->deleteJson("/admin/frota/modelos-3d/{$daA->id}")->assertOk();

        $this->assertSoftDeleted('frota_modelos_3d', ['id' => $daA->id]);
        $this->assertNull($veiculoA->fresh()->modelo_3d_id);
        $this->assertNotSoftDeleted('frota_modelos_3d', ['id' => $padrao->id]);
        $this->assertNotSoftDeleted('frota_modelos_3d', ['id' => $daB->id]);
    }

    public function test_excluir_modelo_desvincula_os_veiculos_de_todas_as_filiais(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index');
        $filial1 = Obra::create(['company_id' => $empresaA->id, 'nome_fantasia' => 'Filial 1']);
        $filial2 = Obra::create(['company_id' => $empresaA->id, 'nome_fantasia' => 'Filial 2']);
        $usuarioA->obras()->attach([$filial1->id, $filial2->id]);
        $daA = $this->modelo('Caminhão da A', $empresaA->id);
        $naFilial1 = $this->criarVeiculo($empresaA, ['obra_id' => $filial1->id, 'modelo_3d_id' => $daA->id]);
        $naFilial2 = $this->criarVeiculo($empresaA, ['obra_id' => $filial2->id, 'modelo_3d_id' => $daA->id]);

        $this->comContexto($usuarioA, $empresaA)->withSession(['current_obra_id' => $filial1->id])
            ->deleteJson("/admin/frota/modelos-3d/{$daA->id}")->assertOk();

        $this->assertNull($naFilial1->fresh()->modelo_3d_id);
        $this->assertNull($naFilial2->fresh()->modelo_3d_id);
    }

    public function test_veiculo_so_recebe_modelo_que_a_empresa_ve(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.veiculos.index');
        $padrao = $this->modelo('Caminhão padrão', null);
        $daB = $this->modelo('Caminhão da B', $empresaB->id);
        $veiculoA = $this->criarVeiculo($empresaA);
        $veiculoB = $this->criarVeiculo($empresaB);

        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/veiculos/{$veiculoA->id}/modelo-3d", ['modelo_3d_id' => $daB->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('modelo_3d_id');
        $this->assertNull($veiculoA->fresh()->modelo_3d_id);

        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/veiculos/{$veiculoA->id}/modelo-3d", ['modelo_3d_id' => $padrao->id])
            ->assertOk();
        $this->assertSame($padrao->id, $veiculoA->fresh()->modelo_3d_id);

        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/veiculos/{$veiculoB->id}/modelo-3d", ['modelo_3d_id' => $padrao->id])
            ->assertNotFound();
        $this->assertNull($veiculoB->fresh()->modelo_3d_id);

        $this->comContexto($usuarioA, $empresaA)
            ->putJson("/admin/frota/veiculos/{$veiculoA->id}/modelo-3d", ['modelo_3d_id' => null])
            ->assertOk();
        $this->assertNull($veiculoA->fresh()->modelo_3d_id);
    }

    public function test_defeito_so_e_registrado_em_veiculo_da_propria_empresa_e_nao_duplica(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');
        $padrao = $this->modelo('Caminhão padrão', null);
        $veiculoA = $this->criarVeiculo($empresaA, ['modelo_3d_id' => $padrao->id]);
        $veiculoB = $this->criarVeiculo($empresaB);
        $dados = fn ($veiculo) => [
            'veiculo_id' => $veiculo->id, 'tipo' => 'Amassado', 'descricao' => 'Para-choque amassado na manobra',
            'parte_nome' => 'Para-choque_dianteiro', 'ponto_modelo' => [0.1, 0.5, -1.2],
        ];

        $this->comContexto($usuarioA, $empresaA)->postJson('/admin/frota/defeitos-3d', $dados($veiculoB))->assertNotFound();
        $this->assertSame(0, Defeito::withoutGlobalScopes()->count());

        $uuid = (string) Str::uuid();
        $id = $this->comContexto($usuarioA, $empresaA)
            ->postJson('/admin/frota/defeitos-3d', $dados($veiculoA) + ['client_uuid' => $uuid])
            ->assertCreated()
            ->assertJsonPath('defeito.status', Defeito::STATUS_ABERTO)
            ->json('defeito.id');

        $defeito = Defeito::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame($empresaA->id, (int) $defeito->company_id);
        $this->assertSame($usuarioA->id, (int) $defeito->user_id);
        $this->assertSame($padrao->id, (int) $defeito->modelo_3d_id);
        $this->assertSame([0.1, 0.5, -1.2], $defeito->ponto_modelo);

        // Reenvio da fila offline do celular: devolve o mesmo defeito.
        $this->comContexto($usuarioA, $empresaA)
            ->postJson('/admin/frota/defeitos-3d', $dados($veiculoA) + ['client_uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('defeito.id', $id);
        $this->assertSame(1, Defeito::withoutGlobalScopes()->count());

        // O mesmo client_uuid gravado por outro usuário: não devolve o defeito alheio.
        $outroUuid = (string) Str::uuid();
        $this->criarRegistro(Defeito::class, $empresaA, [
            'veiculo_id' => $veiculoA->id, 'user_id' => $usuarioA->id + 1000, 'client_uuid' => $outroUuid,
            'status' => 'aberto', 'lido' => false,
        ]);
        $this->comContexto($usuarioA, $empresaA)
            ->postJson('/admin/frota/defeitos-3d', $dados($veiculoA) + ['client_uuid' => $outroUuid])
            ->assertStatus(409);
        $this->assertSame(1, Defeito::withoutGlobalScopes()->where('client_uuid', $outroUuid)->count());
    }

    public function test_defeito_de_outra_empresa_nao_aparece_nem_e_alterado(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');
        $veiculoA = $this->criarVeiculo($empresaA);
        $veiculoB = $this->criarVeiculo($empresaB);
        $defeitoA = $this->criarRegistro(Defeito::class, $empresaA, ['veiculo_id' => $veiculoA->id, 'status' => 'aberto', 'lido' => false]);
        $defeitoB = $this->criarRegistro(Defeito::class, $empresaB, ['veiculo_id' => $veiculoB->id, 'status' => 'aberto', 'lido' => false]);

        $ids = collect($this->comContexto($usuarioA, $empresaA)->getJson('/admin/frota/defeitos-3d')->assertOk()->json('defeitos'))->pluck('id');
        $this->assertEquals([$defeitoA->id], $ids->all());

        $this->comContexto($usuarioA, $empresaA)->getJson("/admin/frota/defeitos-3d/{$defeitoB->id}")->assertNotFound();
        $this->comContexto($usuarioA, $empresaA)
            ->patchJson("/admin/frota/defeitos-3d/{$defeitoB->id}", ['status' => Defeito::STATUS_RESOLVIDO])
            ->assertNotFound();
        $this->assertSame('aberto', Defeito::withoutGlobalScopes()->find($defeitoB->id)->status);

        $this->comContexto($usuarioA, $empresaA)
            ->patchJson("/admin/frota/defeitos-3d/{$defeitoA->id}", ['status' => Defeito::STATUS_EM_ANDAMENTO, 'lido' => true])
            ->assertOk()
            ->assertJsonPath('defeito.status', Defeito::STATUS_EM_ANDAMENTO)
            ->assertJsonPath('defeito.lido', true);
    }

    public function test_sem_empresa_selecionada_master_ve_todos_os_modelos_e_usuario_comum_so_o_padrao(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas('manager');
        $this->modelo('Caminhão padrão', null);
        $this->modelo('Caminhão da A', $empresaA->id);
        $this->modelo('Caminhão da B', $empresaB->id);

        $this->actingAs($usuarioA);
        Session::forget('current_company_id');
        $this->assertSame(['Caminhão padrão'], $this->comoNoNavegador(fn () => Modelo3D::query()->pluck('nome')->all()));

        $this->actingAs(User::factory()->create(['type' => 'super_admin']));
        $this->assertSame(3, $this->comoNoNavegador(fn () => Modelo3D::query()->count()));
    }

    public function test_tela_de_defeitos_mostra_so_os_dados_da_empresa(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');
        $padrao = $this->modelo('Caminhão padrão', null, ['Cabine', 'Para-choque_dianteiro']);
        $this->modelo('Caminhão da A', $empresaA->id);
        $this->modelo('Caminhão da B', $empresaB->id);
        $veiculoA = $this->criarVeiculo($empresaA, ['modelo_3d_id' => $padrao->id]);
        $veiculoB = $this->criarVeiculo($empresaB);
        $defeitoA = $this->criarRegistro(Defeito::class, $empresaA, [
            'veiculo_id' => $veiculoA->id, 'modelo_3d_id' => $padrao->id, 'parte_nome' => 'Para-choque_dianteiro',
            'status' => 'aberto', 'lido' => false,
        ]);
        $this->criarRegistro(Defeito::class, $empresaB, ['veiculo_id' => $veiculoB->id, 'status' => 'aberto', 'lido' => false]);

        $this->comContexto($usuarioA, $empresaA)->get('/admin/frota/defeitos-3d')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Frota/Defeitos3D/Index')
                ->has('defeitos.data', 1)
                ->where('defeitos.data.0.id', $defeitoA->id)
                ->where('defeitos.data.0.peca', 'Para-choque dianteiro')
                ->where('defeitos.data.0.modelo_3d.id', $padrao->id)
                ->where('naoLidos', 1)
                ->has('veiculos', 1)
                ->where('veiculos.0.id', $veiculoA->id)
                ->where('modelos', fn ($modelos) => collect($modelos)->pluck('nome')->sort()->values()->all() === ['Caminhão da A', 'Caminhão padrão']));
    }

    public function test_gerar_manutencao_abre_uma_corretiva_so_uma_vez(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');
        $veiculoA = $this->criarVeiculo($empresaA);
        $veiculoB = $this->criarVeiculo($empresaB);
        $defeitoA = $this->criarRegistro(Defeito::class, $empresaA, [
            'veiculo_id' => $veiculoA->id, 'tipo' => 'Vazamento', 'descricao' => 'Óleo pingando no eixo', 'status' => 'aberto', 'lido' => false,
        ]);
        $defeitoB = $this->criarRegistro(Defeito::class, $empresaB, ['veiculo_id' => $veiculoB->id, 'status' => 'aberto', 'lido' => false]);

        $this->comContexto($usuarioA, $empresaA)->post("/admin/frota/defeitos-3d/{$defeitoA->id}/manutencao")
            ->assertRedirect()->assertSessionHas('success');

        $manutencao = VeiculoManutencao::withoutGlobalScopes()->sole();
        $this->assertSame($empresaA->id, (int) $manutencao->company_id);
        $this->assertSame($veiculoA->id, (int) $manutencao->veiculo_id);
        $this->assertSame('Corretiva', $manutencao->tipo);
        $this->assertSame(1, $manutencao->situacao);
        $this->assertStringContainsString("Defeito 3D #{$defeitoA->id}: Vazamento", $manutencao->descricao);
        $this->assertStringContainsString('Óleo pingando no eixo', $manutencao->descricao);

        $defeitoA = Defeito::withoutGlobalScopes()->find($defeitoA->id);
        $this->assertSame($manutencao->id, (int) $defeitoA->manutencao_id);
        $this->assertSame(Defeito::STATUS_EM_ANDAMENTO, $defeitoA->status);

        // De novo: não abre outra.
        $this->comContexto($usuarioA, $empresaA)->post("/admin/frota/defeitos-3d/{$defeitoA->id}/manutencao")
            ->assertRedirect()->assertSessionHas('error');
        // Defeito de outra empresa.
        $this->comContexto($usuarioA, $empresaA)->post("/admin/frota/defeitos-3d/{$defeitoB->id}/manutencao")->assertNotFound();

        $this->assertSame(1, VeiculoManutencao::withoutGlobalScopes()->count());
        $this->assertNull(Defeito::withoutGlobalScopes()->find($defeitoB->id)->manutencao_id);
    }

    public function test_dois_cliques_ao_mesmo_tempo_nao_abrem_duas_manutencoes(): void
    {
        [$empresaA, $usuarioA] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');
        $veiculoA = $this->criarVeiculo($empresaA);
        $defeito = $this->criarRegistro(Defeito::class, $empresaA, [
            'veiculo_id' => $veiculoA->id, 'tipo' => 'Trinca', 'descricao' => 'Para-brisa trincado', 'status' => 'aberto', 'lido' => false,
        ]);

        // A segunda requisição já leu o defeito (sem manutenção) quando a primeira grava.
        $lidoPelaSegunda = Defeito::withoutGlobalScopes()->findOrFail($defeito->id);
        $this->comContexto($usuarioA, $empresaA)->post("/admin/frota/defeitos-3d/{$defeito->id}/manutencao")
            ->assertSessionHas('success');

        $this->actingAs($usuarioA);
        Session::put('current_company_id', $empresaA->id);
        $resposta = app(Defeito3DController::class)->gerarManutencao($lidoPelaSegunda);

        $this->assertSame('Este defeito já tem uma manutenção.', $resposta->getSession()->get('error'));
        $this->assertSame(1, VeiculoManutencao::withoutGlobalScopes()->count());
    }

    public function test_tela_da_biblioteca_abre_os_arquivos_com_a_permissao_da_biblioteca(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        // Só a biblioteca, sem o módulo Defeitos 3D.
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index');
        $padrao = $this->modelo('Caminhão padrão', null, ['Cabine']);
        $daB = $this->modelo('Caminhão da B', $empresaB->id);

        $url = null;
        $this->comContexto($usuarioA, $empresaA)->get('/admin/frota/modelos-3d')
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$url, $padrao) {
                $page->component('Admin/Frota/Modelos3D/Index')
                    ->has('modelos', 1)
                    ->where('modelos.0.id', $padrao->id)
                    ->where('modelos.0.pecas', 1)
                    ->where('modelos.0.nomes.Cabine.rotulo', 'Cabine')
                    ->where('modelos.0.url', function ($u) use (&$url) { $url = $u; return str_contains($u, '/admin/frota/modelos-3d/'); })
                    ->etc();
            });

        $this->comContexto($usuarioA, $empresaA)->get($url)->assertOk();
        $this->comContexto($usuarioA, $empresaA)->get("/admin/frota/modelos-3d/{$daB->id}/arquivo")->assertNotFound();
        // A rota do módulo Defeitos 3D continua fechada para este usuário.
        $this->comContexto($usuarioA, $empresaA)->get($padrao->urlArquivo())->assertForbidden();
    }

    public function test_permissao_do_modulo_e_respeitada(): void
    {
        [$empresaA, $usuarioA] = $this->duasEmpresas();
        $veiculoA = $this->criarVeiculo($empresaA);
        $novo = ['veiculo_id' => $veiculoA->id, 'tipo' => 'Trinca', 'descricao' => 'Trinca no vidro'];

        // Sem permissão nenhuma.
        $this->comContexto($usuarioA, $empresaA)->getJson('/admin/frota/defeitos-3d')->assertForbidden();
        $this->comContexto($usuarioA, $empresaA)->getJson('/admin/frota/modelos-3d')->assertForbidden();

        // Só listar: vê a lista, mas não registra defeito.
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index', ['list']);
        $this->comContexto($usuarioA, $empresaA)->getJson('/admin/frota/defeitos-3d')->assertOk();
        $this->comContexto($usuarioA, $empresaA)->postJson('/admin/frota/defeitos-3d', $novo)->assertForbidden();
        $this->assertSame(0, Defeito::withoutGlobalScopes()->count());
    }

    public function test_le_o_nome_das_pecas_de_dentro_do_glb(): void
    {
        $biblioteca = new BibliotecaModelos3D;

        $this->assertSame(
            ['Para-choque_dianteiro', 'Cabine'],
            $biblioteca->nomesDasMalhas($this->glb(['Para-choque_dianteiro', 'Cabine', 'Cabine'])),
        );
        $this->assertSame('Para-choque dianteiro', $biblioteca->rotuloPadrao('Para-choque_dianteiro'));

        $this->expectException(InvalidArgumentException::class);
        $biblioteca->nomesDasMalhas("PK\x03\x04 um zip qualquer, não um GLB");
    }

    public function test_comando_importa_para_a_biblioteca_padrao_sem_duplicar(): void
    {
        Storage::fake('local');
        $pasta = sys_get_temp_dir().'/defeitos3d-'.Str::random(8);
        mkdir($pasta);
        file_put_contents("{$pasta}/caminhao.glb", $this->glb(['Cabine', 'Chassi']));
        file_put_contents("{$pasta}/nomes.json", json_encode(['Cabine' => 'Cabine do motorista']));

        try {
            $argumentos = ['arquivo' => "{$pasta}/caminhao.glb", '--nome' => 'Caminhão azul', '--nomes' => "{$pasta}/nomes.json"];
            $this->artisan('frota:importar-modelo-3d', $argumentos)->assertSuccessful();

            $modelo = Modelo3D::withoutGlobalScopes()->where('nome', 'Caminhão azul')->firstOrFail();
            $this->assertNull($modelo->company_id);
            $this->assertStringStartsWith('frota/3d/padrao/', $modelo->arquivo);
            $this->assertSame(
                ['Cabine' => 'Cabine do motorista', 'Chassi' => 'Chassi'],
                $modelo->pecas()->withoutGlobalScopes()->orderBy('id')->pluck('rotulo', 'parte_nome')->all(),
            );

            $this->artisan('frota:importar-modelo-3d', $argumentos)
                ->expectsOutputToContain('já está na biblioteca')
                ->assertSuccessful();
            $this->assertSame(1, Modelo3D::withoutGlobalScopes()->count());

            $this->artisan('frota:importar-modelo-3d', ['arquivo' => "{$pasta}/nao-existe.glb"])->assertFailed();
        } finally {
            array_map('unlink', glob("{$pasta}/*"));
            rmdir($pasta);
        }
    }

    public function test_modelo_protegido_sai_cifrado_e_a_chave_so_para_quem_ve_o_modelo(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index');
        $this->liberar($usuarioA, $empresaA, 'admin.frota.defeitos-3d.index');
        $glb = $this->glb(['Cabine', 'Chassi']);
        $comprado = app(BibliotecaModelos3D::class)->guardar($glb, 'Fresadora', null, protegido: true);
        $comum = $this->modelo('Caminhão padrão', null);
        $daB = app(BibliotecaModelos3D::class)->guardar($glb, 'Comprado pela B', $empresaB->id, protegido: true);

        // No disco e no banco, nada aberto.
        $this->assertStringEndsWith('.sm3d', $comprado->arquivo);
        $this->assertStringNotContainsString('Cabine', Storage::disk('local')->get($comprado->arquivo));
        $this->assertNotSame($comprado->chave, DB::table('frota_modelos_3d')->where('id', $comprado->id)->value('chave'));
        $this->assertNotSame($comprado->chave, $daB->chave);
        $this->assertSame(['Cabine', 'Chassi'], $comprado->pecas()->withoutGlobalScopes()->orderBy('id')->pluck('parte_nome')->all());

        $app = fn () => $this->comContexto($usuarioA, $empresaA);
        $lista = $app()->getJson('/admin/frota/modelos-3d')->assertOk();
        $this->assertStringNotContainsString($comprado->chave, $lista->getContent());
        $modelos = collect($lista->json('modelos'))->keyBy('nome');
        $this->assertNull($modelos['Caminhão padrão']['url_chave']);
        $this->assertArrayNotHasKey('chave', $modelos['Fresadora']);

        $resposta = $app()->get($modelos['Fresadora']['url'])->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringContainsString('fresadora.sm3d', $resposta->headers->get('Content-Disposition'));
        $arquivo = $resposta->streamedContent();
        $this->assertSame(strlen($arquivo), $comprado->tamanho_bytes);

        foreach ([$modelos['Fresadora']['url_chave'], "/admin/frota/modelos-3d/{$comprado->id}/chave"] as $url) {
            $chave = $app()->getJson($url)->assertOk();
            $this->assertStringContainsString('no-store', $chave->headers->get('Cache-Control'));
            $this->assertSame($glb, $this->abrir($arquivo, $chave->json('chave')));
        }

        // Modelo comum não tem chave; o da outra empresa não existe para esta.
        foreach (['defeitos-3d/modelos', 'modelos-3d'] as $rota) {
            $app()->getJson("/admin/frota/{$rota}/{$comum->id}/chave")->assertNotFound();
            $app()->getJson("/admin/frota/{$rota}/{$daB->id}/chave")->assertNotFound();
        }
    }

    public function test_chave_exige_a_permissao_do_modulo(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA] = $this->duasEmpresas();
        $comprado = app(BibliotecaModelos3D::class)->guardar($this->glb(['Cabine']), 'Fresadora', null, protegido: true);
        $rotas = ["/admin/frota/defeitos-3d/modelos/{$comprado->id}/chave", "/admin/frota/modelos-3d/{$comprado->id}/chave"];

        foreach ($rotas as $rota) {
            $this->comContexto($usuarioA, $empresaA)->getJson($rota)->assertForbidden();
        }
        $this->liberar($usuarioA, $empresaA, 'admin.frota.modelos-3d.index', ['list']);
        $this->comContexto($usuarioA, $empresaA)->getJson($rotas[1])->assertForbidden();
    }

    public function test_comando_importa_modelo_protegido_e_avisa_se_ja_existe_aberto(): void
    {
        Storage::fake('local');
        $arquivo = tempnam(sys_get_temp_dir(), 'glb');
        file_put_contents($arquivo, $glb = $this->glb(['Cabine']));

        try {
            $aberto = app(BibliotecaModelos3D::class)->guardar($glb, 'Aberto', null);
            $argumentos = ['arquivo' => $arquivo, '--nome' => 'Fresadora', '--protegido' => true];
            $this->artisan('frota:importar-modelo-3d', $argumentos)->expectsOutputToContain('SEM proteção')->assertFailed();

            $aberto->delete();
            $this->artisan('frota:importar-modelo-3d', $argumentos)->expectsOutputToContain('Arquivo protegido')->assertSuccessful();
            $this->artisan('frota:importar-modelo-3d', $argumentos)->expectsOutputToContain('já está na biblioteca')->assertSuccessful();

            $modelo = Modelo3D::withoutGlobalScopes()->whereNull('deleted_at')->sole();
            $this->assertTrue($modelo->ehProtegido());
            $this->assertSame($glb, $this->abrir(Storage::disk('local')->get($modelo->arquivo), $modelo->chave));
        } finally {
            unlink($arquivo);
        }
    }

    // ---------------------------------------------------------------------

    /** Abre o arquivo protegido como o navegador faz (arquivo3d.js). */
    private function abrir(string $arquivo, string $chave): string|false
    {
        $this->assertSame("SM3D\x01", substr($arquivo, 0, 5));

        return openssl_decrypt(substr($arquivo, 17, -16), 'aes-256-gcm', base64_decode($chave), OPENSSL_RAW_DATA, substr($arquivo, 5, 12), substr($arquivo, -16));
    }

    /**
     * Libera o módulo para o usuário. Usa o módulo cadastrado pela migration quando
     * existe (o mesmo que o controle de acesso encontra pela rota).
     */
    private function liberar(User $usuario, Company $empresa, string $rotaIndex, array $habilidades = self::TODAS_AS_HABILIDADES): void
    {
        $modulo = Module::where('route_name', $rotaIndex)->orderBy('id')->first()
            ?? Module::create([
                'name' => $rotaIndex, 'slug' => str_replace('.', '-', $rotaIndex), 'route_name' => $rotaIndex,
                'is_active' => true, 'show_in_menu' => false,
            ]);

        $permissao = ['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id];
        foreach (['list', 'view', 'create', 'edit', 'delete'] as $habilidade) {
            $permissao["can_{$habilidade}"] = in_array($habilidade, $habilidades, true);
        }
        ModulePermission::withoutGlobalScopes()->create($permissao);
    }

    private function modelo(string $nome, ?int $empresa, array $pecas = ['Cabine', 'Para-choque_dianteiro']): Modelo3D
    {
        return app(BibliotecaModelos3D::class)->guardar($this->glb($pecas), $nome, $empresa);
    }

    /** GLB mínimo: só o cabeçalho e o bloco JSON com um objeto por peça. */
    private function glb(array $pecas): string
    {
        $gltf = ['asset' => ['version' => '2.0'], 'meshes' => [], 'nodes' => []];
        foreach ($pecas as $i => $nome) {
            $gltf['meshes'][] = ['primitives' => []];
            $gltf['nodes'][] = ['name' => $nome, 'mesh' => $i];
        }
        $gltf['nodes'][] = ['name' => 'Raiz', 'children' => array_keys($pecas)]; // sem malha: não é peça

        $json = json_encode($gltf, JSON_UNESCAPED_UNICODE);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);

        return 'glTF'.pack('VV', 2, 20 + strlen($json)).pack('VV', strlen($json), 0x4E4F534A).$json;
    }
}
