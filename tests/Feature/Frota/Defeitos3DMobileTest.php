<?php

namespace Tests\Feature\Frota;

use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\Modelo3D;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\ModulePermission;
use App\Models\Obra;
use App\Models\User;
use App\Services\Frota\BibliotecaModelos3D;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Isolamento\IsolamentoTestCase;

/**
 * Defeitos 3D pelo app de campo (/mobile) e avisos de defeito novo no painel.
 *
 * O motorista toca a peça no modelo 3D e registra o defeito, inclusive sem rede:
 * a fila do aparelho reenvia com o mesmo client_uuid e o servidor não duplica.
 * Tudo fica na empresa e na filial do veículo.
 */
class Defeitos3DMobileTest extends IsolamentoTestCase
{
    public function test_motorista_registra_defeito_pelo_app_e_o_reenvio_nao_duplica(): void
    {
        Storage::fake('local');
        [$empresaA, $motorista] = $this->duasEmpresas('motorista');
        $this->permitir($motorista, $empresaA, ['list', 'view', 'create']);
        $this->permitirPorSlug($motorista, $empresaA, 'frota.veiculos', ['list', 'view']);
        $padrao = $this->modelo('Caminhão padrão', null);
        $veiculo = $this->criarVeiculo($empresaA, ['modelo_3d_id' => $padrao->id]);

        // A tela do app abre, e a lista de veículos do app já diz qual é o modelo 3D.
        $this->comContexto($motorista, $empresaA)->get("/mobile/veiculos/{$veiculo->id}/defeitos")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Mobile/Veiculos/Defeitos/Create')->where('veiculoId', (string) $veiculo->id));
        $this->comContexto($motorista, $empresaA)->getJson('/api/mobile/veiculos')
            ->assertOk()
            ->assertJsonPath('data.0.modelo_3d_id', $padrao->id);

        // Modelo, nomes das peças e arquivo para guardar no aparelho.
        $arquivo = $this->comContexto($motorista, $empresaA)->getJson("/api/mobile/defeitos-3d/modelos/{$padrao->id}")
            ->assertOk()
            ->assertJsonPath('modelo.hash', $padrao->hash)
            ->assertJsonPath('modelo.chave', null)
            ->assertJsonPath('pecas.Para-choque_dianteiro.rotulo', 'Para-choque dianteiro')
            ->json('modelo.arquivo');
        $glb = $this->comContexto($motorista, $empresaA)->get('/api/mobile'.$arquivo);
        $glb->assertOk()->assertHeader('Content-Type', 'model/gltf-binary');
        $this->assertSame(Storage::disk('local')->get($padrao->arquivo), $glb->streamedContent());

        // Registrado sem rede há uma hora; o aparelho manda a hora em UTC.
        $uuid = (string) Str::uuid();
        $hora = now()->subHour()->startOfSecond();
        $dados = $this->dados($veiculo, $uuid) + [
            'modelo_3d_id' => $padrao->id,
            'latitude' => -23.5505199, 'longitude' => -46.6333094, 'precisao_m' => 12.5,
            'registrado_em' => $hora->copy()->utc()->toIso8601ZuluString(),
        ];

        $id = $this->comContexto($motorista, $empresaA)->postJson('/api/mobile/defeitos-3d', $dados)
            ->assertCreated()
            ->assertJsonPath('data.client_uuid', $uuid)
            ->assertJsonPath('data.meu', true)
            ->assertJsonPath('data.status', Defeito::STATUS_ABERTO)
            ->assertJsonPath('data.peca', 'Para-choque dianteiro')
            ->json('data.id');

        $defeito = Defeito::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame($empresaA->id, (int) $defeito->company_id);
        $this->assertSame($motorista->id, (int) $defeito->user_id);
        $this->assertSame($padrao->id, (int) $defeito->modelo_3d_id);
        $this->assertSame([0.1, 0.5, -1.2], $defeito->ponto_modelo);
        $this->assertEqualsWithDelta(-23.5505199, $defeito->latitude, 0.0000001);
        $this->assertEqualsWithDelta(12.5, $defeito->precisao_m, 0.001);
        $this->assertNull($defeito->geo_erro);
        $this->assertFalse($defeito->lido);
        $this->assertTrue($defeito->registrado_em->equalTo($hora), 'A hora do aparelho deve ser gravada no fuso do sistema.');

        // A fila reenvia (resposta perdida ou envio em segundo plano): devolve o mesmo.
        $this->comContexto($motorista, $empresaA)->postJson('/api/mobile/defeitos-3d', $dados)
            ->assertOk()
            ->assertJsonPath('data.id', $id);
        $this->assertSame(1, Defeito::withoutGlobalScopes()->count());

        // Mesmo depois de excluído no painel, o reenvio não recria o defeito.
        $defeito->delete();
        $this->comContexto($motorista, $empresaA)->postJson('/api/mobile/defeitos-3d', $dados)
            ->assertOk()
            ->assertJsonPath('data.id', $id);
        $this->assertSame(1, Defeito::withoutGlobalScopes()->withTrashed()->count());
    }

    public function test_app_recebe_modelo_protegido_cifrado_e_a_chave_dele(): void
    {
        Storage::fake('local');
        [$empresaA, $motorista, $empresaB] = $this->duasEmpresas('motorista');
        $this->permitir($motorista, $empresaA, ['list', 'view', 'create']);
        $glb = $this->glb(['Cabine']);
        $comprado = app(BibliotecaModelos3D::class)->guardar($glb, 'Fresadora', null, protegido: true);
        $daB = app(BibliotecaModelos3D::class)->guardar($glb, 'Comprado pela B', $empresaB->id, protegido: true);

        $modelo = $this->comContexto($motorista, $empresaA)->getJson("/api/mobile/defeitos-3d/modelos/{$comprado->id}")
            ->assertOk()->json('modelo');
        $arquivo = $this->comContexto($motorista, $empresaA)->get('/api/mobile'.$modelo['arquivo'])->assertOk()->streamedContent();

        $this->assertStringNotContainsString('Cabine', $arquivo);
        $this->assertSame($glb, openssl_decrypt(substr($arquivo, 17, -16), 'aes-256-gcm', base64_decode($modelo['chave']), OPENSSL_RAW_DATA, substr($arquivo, 5, 12), substr($arquivo, -16)));
        $this->comContexto($motorista, $empresaA)->getJson("/api/mobile/defeitos-3d/modelos/{$daB->id}")->assertNotFound();
    }

    public function test_sem_gps_grava_o_motivo_e_relogio_adiantado_nao_cria_defeito_no_futuro(): void
    {
        [$empresaA, $motorista] = $this->duasEmpresas('motorista');
        $this->permitir($motorista, $empresaA, ['list', 'view', 'create']);
        $veiculo = $this->criarVeiculo($empresaA);

        $id = $this->comContexto($motorista, $empresaA)->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, (string) Str::uuid()) + [
            'geo_erro' => 'Permissão de localização negada no aparelho.',
            'registrado_em' => now()->addDay()->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $defeito = Defeito::withoutGlobalScopes()->findOrFail($id);
        $this->assertNull($defeito->latitude);
        $this->assertSame('Permissão de localização negada no aparelho.', $defeito->geo_erro);
        $this->assertTrue($defeito->registrado_em->lessThanOrEqualTo(now()));
        $this->assertNull($defeito->modelo_3d_id, 'Veículo sem modelo 3D: o defeito fica só com a descrição.');

        // O id da fila local ("defeitos_3d_<uuid>") não é aceito: precisa ser um UUID.
        $this->comContexto($motorista, $empresaA)
            ->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, 'defeitos_3d_'.Str::uuid()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_uuid');
        $this->comContexto($motorista, $empresaA)
            ->postJson('/api/mobile/defeitos-3d', ['veiculo_id' => $veiculo->id, 'client_uuid' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo', 'descricao']);
    }

    public function test_app_nao_ve_nem_registra_nada_de_outra_empresa(): void
    {
        Storage::fake('local');
        [$empresaA, $motorista, $empresaB] = $this->duasEmpresas('motorista');
        $this->permitir($motorista, $empresaA, ['list', 'view', 'create']);
        $padrao = $this->modelo('Caminhão padrão', null);
        $daA = $this->modelo('Caminhão da A', $empresaA->id);
        $daB = $this->modelo('Caminhão da B', $empresaB->id);
        $veiculoA = $this->criarVeiculo($empresaA, ['modelo_3d_id' => $daA->id]);
        $veiculoB = $this->criarVeiculo($empresaB, ['modelo_3d_id' => $daB->id]);
        $outroDeA = $this->criarUsuario($empresaA, 'motorista');
        $doColega = $this->criarRegistro(Defeito::class, $empresaA, [
            'veiculo_id' => $veiculoA->id, 'user_id' => $outroDeA->id, 'client_uuid' => (string) Str::uuid(),
            'status' => 'aberto', 'lido' => false,
        ]);
        $uuidDeB = (string) Str::uuid();
        $deB = $this->criarRegistro(Defeito::class, $empresaB, [
            'veiculo_id' => $veiculoB->id, 'client_uuid' => $uuidDeB, 'status' => 'aberto', 'lido' => false,
        ]);

        $app = fn () => $this->comContexto($motorista, $empresaA);

        // Arquivo GLB e modelo de outra empresa: 404. Padrão e da própria empresa: abrem.
        $app()->get("/api/mobile/defeitos-3d/modelos/{$daB->id}/arquivo")->assertNotFound();
        $app()->getJson("/api/mobile/defeitos-3d/modelos/{$daB->id}")->assertNotFound();
        $app()->get("/api/mobile/defeitos-3d/modelos/{$padrao->id}/arquivo")->assertOk();
        $app()->get("/api/mobile/defeitos-3d/modelos/{$daA->id}/arquivo")->assertOk();

        // Veículo de outra empresa: não lista, não registra, nem com o modelo de B.
        $app()->getJson("/api/mobile/veiculos/{$veiculoB->id}/defeitos-3d")->assertNotFound();
        $app()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculoB, (string) Str::uuid()))->assertNotFound();
        $this->assertSame(0, Defeito::withoutGlobalScopes()->where('veiculo_id', $veiculoB->id)->whereKeyNot($deB->id)->count());

        // O modelo de B mandado junto com um veículo de A é trocado pelo modelo do veículo.
        $id = $app()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculoA, (string) Str::uuid()) + ['modelo_3d_id' => $daB->id])
            ->assertCreated()->json('data.id');
        $this->assertSame($daA->id, (int) Defeito::withoutGlobalScopes()->find($id)->modelo_3d_id);

        // O client_uuid de um defeito de B não devolve o defeito de B: vira um defeito novo em A.
        $novo = $app()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculoA, $uuidDeB))->assertCreated()->json('data');
        $this->assertNotSame($deB->id, $novo['id']);
        $this->assertSame($empresaA->id, (int) Defeito::withoutGlobalScopes()->find($novo['id'])->company_id);

        // A lista do veículo traz só os defeitos dele; o client_uuid do colega não sai.
        $lista = collect($app()->getJson("/api/mobile/veiculos/{$veiculoA->id}/defeitos-3d")->assertOk()->json('data'))->keyBy('id');
        $this->assertEqualsCanonicalizing([$doColega->id, $id, $novo['id']], $lista->keys()->all());
        $this->assertFalse($lista[$doColega->id]['meu']);
        $this->assertNull($lista[$doColega->id]['client_uuid']);
        $this->assertArrayNotHasKey('latitude', $lista[$id], 'A localização não sai na lista do app.');
    }

    public function test_app_respeita_a_filial_do_veiculo(): void
    {
        [$empresaA, $motorista] = $this->duasEmpresas('motorista');
        $this->permitir($motorista, $empresaA, ['list', 'view', 'create']);
        $filial1 = Obra::create(['company_id' => $empresaA->id, 'nome_fantasia' => 'Filial 1']);
        $filial2 = Obra::create(['company_id' => $empresaA->id, 'nome_fantasia' => 'Filial 2']);
        $motorista->obras()->attach([$filial1->id, $filial2->id]);
        $veiculo1 = $this->criarVeiculo($empresaA, ['obra_id' => $filial1->id]);
        $veiculo2 = $this->criarVeiculo($empresaA, ['obra_id' => $filial2->id]);
        $uuidDaFilial2 = (string) Str::uuid();
        $this->criarRegistro(Defeito::class, $empresaA, [
            'veiculo_id' => $veiculo2->id, 'obra_id' => $filial2->id, 'user_id' => $motorista->id,
            'client_uuid' => $uuidDaFilial2, 'status' => 'aberto', 'lido' => false,
        ]);

        $naFilial1 = fn () => $this->comContexto($motorista, $empresaA)->withSession(['current_obra_id' => $filial1->id]);

        $naFilial1()->get("/mobile/veiculos/{$veiculo2->id}/defeitos")->assertOk(); // só o casco; os dados vêm da API
        $naFilial1()->getJson("/api/mobile/veiculos/{$veiculo2->id}/defeitos-3d")->assertNotFound();
        $naFilial1()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo2, (string) Str::uuid()))->assertNotFound();

        $id = $naFilial1()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo1, (string) Str::uuid()))
            ->assertCreated()->json('data.id');
        $this->assertSame($filial1->id, (int) Defeito::withoutGlobalScopes()->find($id)->obra_id);

        // O mesmo envio já gravado em outra filial não é devolvido nem duplicado.
        $naFilial1()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo1, $uuidDaFilial2))->assertStatus(409);
        $this->assertSame(1, Defeito::withoutGlobalScopes()->where('client_uuid', $uuidDaFilial2)->count());
    }

    public function test_permissao_do_modulo_no_app(): void
    {
        Storage::fake('local');
        [$empresaA, $motorista] = $this->duasEmpresas('motorista');
        $padrao = $this->modelo('Caminhão padrão', null);
        $veiculo = $this->criarVeiculo($empresaA, ['modelo_3d_id' => $padrao->id]);
        $app = fn (?User $u = null) => $this->comContexto($u ?? $motorista, $empresaA);

        // Sem o módulo: nada.
        $app()->get("/mobile/veiculos/{$veiculo->id}/defeitos")->assertForbidden();
        $app()->getJson("/api/mobile/defeitos-3d/modelos/{$padrao->id}")->assertForbidden();
        $app()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, (string) Str::uuid()))->assertForbidden();

        // Só listar: vê os defeitos do veículo, mas não registra nem abre a tela de registro.
        $permissao = $this->permitir($motorista, $empresaA, ['list', 'view']);
        $app()->getJson("/api/mobile/veiculos/{$veiculo->id}/defeitos-3d")->assertOk();
        $app()->get("/mobile/veiculos/{$veiculo->id}/defeitos")->assertForbidden();
        $app()->get("/api/mobile/defeitos-3d/modelos/{$padrao->id}/arquivo")->assertForbidden();
        $app()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, (string) Str::uuid()))->assertForbidden();
        $this->assertSame(0, Defeito::withoutGlobalScopes()->count());

        // Registrar sem listar: registra, mas não vê a lista dos outros.
        $permissao->update(['can_list' => false, 'can_view' => false, 'can_create' => true]);
        $app()->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, (string) Str::uuid()))->assertCreated();
        $app()->getJson("/api/mobile/veiculos/{$veiculo->id}/defeitos-3d")->assertForbidden();

        // A permissão é por empresa: a mesma pessoa em outra empresa não registra.
        $empresaB = $this->criarEmpresa('Empresa B2');
        $motorista->companies()->attach($empresaB->id, ['role' => 'motorista']);
        $veiculoB = $this->criarVeiculo($empresaB);
        $this->comContexto($motorista, $empresaB)->postJson('/api/mobile/defeitos-3d', $this->dados($veiculoB, (string) Str::uuid()))
            ->assertForbidden();

        // Outro usuário da empresa reenviando o client_uuid de um defeito alheio: recusado.
        $colega = $this->criarUsuario($empresaA, 'motorista');
        $this->permitir($colega, $empresaA, ['create']);
        $uuid = Defeito::withoutGlobalScopes()->value('client_uuid');
        $app($colega)->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, $uuid))->assertStatus(409);
        $this->assertSame(1, Defeito::withoutGlobalScopes()->count());

        // Usuário comum (sem acesso ao app): fora do /mobile.
        $comum = $this->criarUsuario($empresaA, 'user');
        $this->permitir($comum, $empresaA, self::TODAS_AS_HABILIDADES);
        $app($comum)->postJson('/api/mobile/defeitos-3d', $this->dados($veiculo, (string) Str::uuid()))->assertForbidden();
    }

    public function test_defeito_do_app_aparece_no_painel_e_no_sino_so_para_a_empresa_certa(): void
    {
        [$empresaA, $motorista, $empresaB] = $this->duasEmpresas('motorista');
        $this->permitir($motorista, $empresaA, ['list', 'view', 'create']);
        $gestorA = $this->criarUsuario($empresaA);
        $this->permitir($gestorA, $empresaA, self::TODAS_AS_HABILIDADES);
        $gestorB = $this->criarUsuario($empresaB);
        $this->permitir($gestorB, $empresaB, self::TODAS_AS_HABILIDADES);
        $semModulo = $this->criarUsuario($empresaA);
        $veiculoA = $this->criarVeiculo($empresaA);

        $id = $this->comContexto($motorista, $empresaA)
            ->postJson('/api/mobile/defeitos-3d', $this->dados($veiculoA, (string) Str::uuid()))
            ->assertCreated()->json('data.id');

        // Painel da empresa A: o defeito está na lista, no sino e no contador do menu.
        $this->assertEquals([$id], collect($this->comContexto($gestorA, $empresaA)->getJson('/admin/frota/defeitos-3d')
            ->assertOk()->json('defeitos'))->pluck('id')->all());
        $this->comContexto($gestorA, $empresaA)->getJson('/avisos')
            ->assertOk()
            ->assertJsonPath('defeitos3d.nao_lidos', 1)
            ->assertJsonPath('defeitos3d.ultimos.0.id', $id)
            ->assertJsonPath('defeitos3d.ultimos.0.veiculo', $veiculoA->prefixo)
            ->assertJsonPath('defeitos3d.ultimos.0.peca', 'Para-choque dianteiro');
        $this->comContexto($gestorA, $empresaA)->get('/admin/frota/defeitos-3d?nao_lidos=1&abrir='.$id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.avisos.defeitos3d', 1)
                ->has('defeitos.data', 1)
                ->where('filtros.abrir', (string) $id));

        // Empresa B e quem não tem o módulo: nada.
        $this->assertSame([], $this->comContexto($gestorB, $empresaB)->getJson('/admin/frota/defeitos-3d')->assertOk()->json('defeitos'));
        $this->comContexto($gestorB, $empresaB)->getJson('/avisos')->assertOk()->assertJsonPath('defeitos3d.nao_lidos', 0);
        $this->comContexto($semModulo, $empresaA)->getJson('/avisos')->assertOk()->assertJsonPath('defeitos3d', null);

        // O defeito que o próprio gestor registra no painel não vira aviso para ele.
        $doGestor = $this->comContexto($gestorA, $empresaA)->postJson('/admin/frota/defeitos-3d', [
            'veiculo_id' => $veiculoA->id, 'tipo' => 'Trinca', 'descricao' => 'Trinca no para-brisa',
        ])->assertCreated()->json('defeito.id');
        $this->comContexto($gestorA, $empresaA)->getJson('/avisos')->assertJsonPath('defeitos3d.nao_lidos', 1);

        // Aberto no painel: some do sino e do filtro "não lidos" (o do gestor segue não lido para a empresa).
        $this->comContexto($gestorA, $empresaA)->patchJson("/admin/frota/defeitos-3d/{$id}", ['lido' => true])->assertOk();
        $this->comContexto($gestorA, $empresaA)->getJson('/avisos')->assertJsonPath('defeitos3d.nao_lidos', 0);
        $this->assertEquals([$doGestor], collect($this->comContexto($gestorA, $empresaA)
            ->getJson('/admin/frota/defeitos-3d?nao_lidos=1')->json('defeitos'))->pluck('id')->all());
    }

    public function test_sino_respeita_a_filial_ativa(): void
    {
        [$empresaA, $gestor] = $this->duasEmpresas('super_admin');
        $this->permitir($gestor, $empresaA, self::TODAS_AS_HABILIDADES);
        $filial1 = Obra::create(['company_id' => $empresaA->id, 'nome_fantasia' => 'Filial 1']);
        $filial2 = Obra::create(['company_id' => $empresaA->id, 'nome_fantasia' => 'Filial 2']);
        $gestor->obras()->attach([$filial1->id, $filial2->id]);
        $veiculo1 = $this->criarVeiculo($empresaA, ['obra_id' => $filial1->id]);
        $veiculo2 = $this->criarVeiculo($empresaA, ['obra_id' => $filial2->id]);
        foreach ([[$veiculo1, $filial1], [$veiculo2, $filial2], [$veiculo2, $filial2]] as [$veiculo, $filial]) {
            $this->criarRegistro(Defeito::class, $empresaA, [
                'veiculo_id' => $veiculo->id, 'obra_id' => $filial->id, 'status' => 'aberto', 'lido' => false,
            ]);
        }

        $sino = fn (?Obra $filial) => $this->comContexto($gestor, $empresaA)
            ->withSession(['current_obra_id' => $filial?->id])
            ->getJson('/avisos')->assertOk()->json('defeitos3d.nao_lidos');

        $this->assertSame(1, $sino($filial1));
        $this->assertSame(2, $sino($filial2));
        $this->assertSame(3, $sino(null)); // visão geral da empresa
    }

    // ---------------------------------------------------------------------

    /** Permissão no módulo Defeitos 3D, achado pelo slug (app) e pela rota (painel). */
    private function permitir(User $usuario, Company $empresa, array $habilidades): ModulePermission
    {
        $modulo = Module::where('slug', 'frota.defeitos-3d')->first()
            ?? Module::create([
                'name' => 'Defeitos 3D', 'slug' => 'frota.defeitos-3d', 'route_name' => 'admin.frota.defeitos-3d.index',
                'is_active' => true, 'show_in_menu' => true,
            ]);

        return $this->concederNoModulo($usuario, $empresa, $modulo, $habilidades);
    }

    private function permitirPorSlug(User $usuario, Company $empresa, string $slug, array $habilidades): void
    {
        $modulo = Module::where('slug', $slug)->first()
            ?? Module::create(['name' => $slug, 'slug' => $slug, 'route_name' => "slug.{$slug}", 'is_active' => true, 'show_in_menu' => false]);
        $this->concederNoModulo($usuario, $empresa, $modulo, $habilidades);
    }

    private function concederNoModulo(User $usuario, Company $empresa, Module $modulo, array $habilidades): ModulePermission
    {
        $permissao = ['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id];
        foreach (self::TODAS_AS_HABILIDADES as $habilidade) {
            $permissao["can_{$habilidade}"] = in_array($habilidade, $habilidades, true);
        }

        return ModulePermission::withoutGlobalScopes()->create($permissao);
    }

    private function dados(Veiculo $veiculo, string $uuid): array
    {
        return [
            'client_uuid' => $uuid,
            'veiculo_id' => $veiculo->id,
            'tipo' => 'Amassado',
            'descricao' => 'Para-choque amassado na manobra do pátio',
            'parte_nome' => 'Para-choque_dianteiro',
            'ponto_modelo' => [0.1, 0.5, -1.2],
            'ponto_local' => [0.01, 0.02, 0.03],
        ];
    }

    private function modelo(string $nome, ?int $empresa, array $pecas = ['Cabine', 'Para-choque_dianteiro']): Modelo3D
    {
        return app(BibliotecaModelos3D::class)->guardar($this->glb($pecas), $nome, $empresa);
    }

    /** GLB mínimo: o cabeçalho e o bloco JSON com um objeto por peça. */
    private function glb(array $pecas): string
    {
        $gltf = ['asset' => ['version' => '2.0'], 'meshes' => [], 'nodes' => []];
        foreach ($pecas as $i => $nome) {
            $gltf['meshes'][] = ['primitives' => []];
            $gltf['nodes'][] = ['name' => $nome, 'mesh' => $i];
        }
        $json = json_encode($gltf, JSON_UNESCAPED_UNICODE);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);

        return 'glTF'.pack('VV', 2, 20 + strlen($json)).pack('VV', strlen($json), 0x4E4F534A).$json;
    }
}
