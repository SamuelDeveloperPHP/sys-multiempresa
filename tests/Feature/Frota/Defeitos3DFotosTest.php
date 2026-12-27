<?php

namespace Tests\Feature\Frota;

use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoEvento;
use App\Models\Frota\DefeitoFoto;
use App\Models\Frota\Veiculo;
use App\Models\Module;
use App\Models\Obra;
use App\Models\User;
use App\Services\Frota\Defeitos\FotosDefeito;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Isolamento\IsolamentoTestCase;

/** Fotos do defeito, no painel e no app, e os defeitos do veículo no modelo 3D. */
class Defeitos3DFotosTest extends IsolamentoTestCase
{
    private const URL = '/admin/frota/defeitos-3d';
    private const APP = '/api/mobile/defeitos-3d';

    private Company $empresa;
    private Company $outra;
    private User $gestor;
    private Veiculo $veiculo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        [$this->empresa, $this->gestor, $this->outra] = $this->duasEmpresas();
        $this->liberar($this->gestor, $this->empresa);
        $this->veiculo = $this->criarVeiculo($this->empresa);
    }

    public function test_app_envia_as_fotos_depois_do_defeito_e_o_reenvio_nao_duplica(): void
    {
        $uuid = (string) Str::uuid();
        $foto = ['client_uuid' => (string) Str::uuid(), 'defeito_uuid' => $uuid, 'foto' => $this->dataUrl(1)];
        // A foto chegou antes: o aparelho deve tentar de novo, e não desistir (4xx tiraria a foto da fila).
        $this->entrar()->postJson(self::APP.'/fotos', $foto)->assertStatus(503);

        $id = $this->doApp($uuid);
        $resposta = $this->entrar()->postJson(self::APP.'/fotos', $foto)->assertCreated()->assertJsonPath('data.defeito_uuid', $uuid)->json('data');
        $this->entrar()->postJson(self::APP.'/fotos', $foto)->assertOk()->assertJsonPath('data.id', $resposta['id']);
        // A mesma imagem com outra chave também não repete.
        $this->entrar()->postJson(self::APP.'/fotos', ['client_uuid' => (string) Str::uuid()] + $foto)->assertOk();
        $this->entrar()->postJson(self::APP.'/fotos', ['client_uuid' => (string) Str::uuid(), 'foto' => $this->dataUrl(2)] + $foto)->assertCreated();
        $this->assertSame([2, 2], [DefeitoFoto::withoutGlobalScopes()->count(), count(Storage::disk('local')->allFiles())]);

        $this->entrar()->get($resposta['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $lista = $this->entrar()->getJson("/api/mobile/veiculos/{$this->veiculo->id}/defeitos-3d")->json('data.0.fotos');
        $this->assertCount(2, $lista);
        $this->assertStringNotContainsString('empresas/', json_encode($lista)); // o caminho do arquivo não sai do servidor
        $this->assertCount(2, $this->entrar()->getJson(self::URL."/{$id}")->json('linha.fotos'));
    }

    public function test_arquivo_que_nao_e_foto_e_recusado_sem_perder_o_defeito(): void
    {
        $uuid = (string) Str::uuid();
        $id = $this->doApp($uuid);
        foreach (['data:image/jpeg;base64,'.base64_encode('<?php echo 1;'), 'data:image/svg+xml;base64,'.base64_encode('<svg/>'), 'lixo'] as $ruim) {
            $this->entrar()->postJson(self::APP.'/fotos', ['client_uuid' => (string) Str::uuid(), 'defeito_uuid' => $uuid, 'foto' => $ruim])->assertStatus(422);
        }
        $this->entrar()->post(self::URL."/{$id}/fotos", ['momento' => 'defeito', 'foto' => UploadedFile::fake()->createWithContent('x.jpg', '<script>')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame([1, 0, []], [Defeito::withoutGlobalScopes()->count(), DefeitoFoto::withoutGlobalScopes()->count(), Storage::disk('local')->allFiles()]);
    }

    public function test_painel_inclui_foto_do_conserto_e_remover_apaga_o_arquivo(): void
    {
        $id = $this->doApp((string) Str::uuid());
        $foto = $this->entrar()->post(self::URL."/{$id}/fotos", ['momento' => 'conserto', 'foto' => $this->arquivo(3)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('foto.momento', 'conserto')->json('foto');
        $this->entrar()->get($foto['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Quem trata não apaga: remover exige a permissão de excluir.
        $mecanico = $this->criarUsuario($this->empresa);
        $this->liberar($mecanico, $this->empresa, ['list', 'view', 'edit']);
        $this->comContexto($mecanico, $this->empresa)->deleteJson(self::URL."/{$id}/fotos/{$foto['id']}")->assertForbidden();
        $this->entrar()->deleteJson(self::URL."/{$id}/fotos/{$foto['id']}")->assertOk();
        $this->assertSame([0, []], [DefeitoFoto::withoutGlobalScopes()->count(), Storage::disk('local')->allFiles()]);
        $this->assertSame([['foto', null, 'Foto do conserto'], ['foto', 'Foto do conserto', null]],
            DefeitoEvento::withoutGlobalScopes()->orderBy('id')->get()->map(fn ($e) => [$e->tipo, $e->de, $e->para])->all());
    }

    public function test_limite_de_fotos_por_defeito(): void
    {
        $id = $this->doApp((string) Str::uuid());
        $defeito = Defeito::withoutGlobalScopes()->findOrFail($id);
        for ($i = 0; $i < FotosDefeito::MAXIMO; $i++) {
            $this->criarRegistro(DefeitoFoto::class, $this->empresa, ['defeito_id' => $id, 'hash' => "h{$i}", 'client_uuid' => null, 'momento' => 'defeito', 'arquivo' => 'x']);
        }
        $this->entrar()->post(self::URL."/{$id}/fotos", ['momento' => 'defeito', 'foto' => $this->arquivo(4)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('message', 'Este defeito já tem 12 fotos. Remova uma para incluir outra.');
        $this->assertSame([], Storage::disk('local')->allFiles("empresas/{$this->empresa->id}"));
        $this->assertSame(FotosDefeito::MAXIMO, $defeito->fotos()->withoutGlobalScopes()->count());
    }

    public function test_foto_nao_atravessa_empresa_filial_nem_defeito(): void
    {
        $uuid = (string) Str::uuid();
        $id = $this->doApp($uuid);
        $outroId = $this->doApp((string) Str::uuid());
        $foto = $this->entrar()->postJson(self::APP.'/fotos', ['client_uuid' => (string) Str::uuid(), 'defeito_uuid' => $uuid, 'foto' => $this->dataUrl(5)])->json('data');
        $this->entrar()->get(self::URL."/{$outroId}/fotos/{$foto['id']}")->assertNotFound();

        $vizinho = $this->criarUsuario($this->outra);
        $this->liberar($vizinho, $this->outra);
        $this->comContexto($vizinho, $this->outra)->get($foto['url'])->assertNotFound();
        $this->comContexto($vizinho, $this->outra)->get(self::URL."/{$id}/fotos/{$foto['id']}")->assertNotFound();
        $this->comContexto($vizinho, $this->outra)->getJson(self::URL."/veiculo/{$this->veiculo->id}")->assertNotFound();
        $this->comContexto($vizinho, $this->outra)->post(self::URL."/{$id}/fotos", ['momento' => 'defeito', 'foto' => $this->arquivo(6)])->assertNotFound();

        // Colega da mesma empresa não põe foto no defeito que outro enviou pelo app.
        $colega = $this->criarUsuario($this->empresa);
        $this->liberar($colega, $this->empresa);
        $this->comContexto($colega, $this->empresa)->postJson(self::APP.'/fotos', ['client_uuid' => (string) Str::uuid(), 'defeito_uuid' => $uuid, 'foto' => $this->dataUrl(7)])->assertStatus(422);

        [$norte, $sul] = [Obra::create(['company_id' => $this->empresa->id, 'nome_fantasia' => 'Norte']), Obra::create(['company_id' => $this->empresa->id, 'nome_fantasia' => 'Sul'])];
        $this->gestor->obras()->attach([$norte->id, $sul->id]);
        Veiculo::withoutGlobalScopes()->whereKey($this->veiculo->id)->update(['obra_id' => $norte->id]);
        $this->entrar()->withSession(['current_obra_id' => $norte->id])->get($foto['url'])->assertOk();
        $this->entrar()->withSession(['current_obra_id' => $sul->id])->get($foto['url'])->assertNotFound();
        $this->assertSame(1, DefeitoFoto::withoutGlobalScopes()->count());
    }

    public function test_defeitos_do_veiculo_e_link_para_defeito_de_outra_pagina(): void
    {
        $ids = array_map(fn () => $this->doApp((string) Str::uuid()), range(1, 27));
        $outroVeiculo = $this->criarVeiculo($this->empresa);
        $this->entrar()->postJson(self::URL, ['veiculo_id' => $outroVeiculo->id, 'tipo' => 'Trinca', 'descricao' => 'x', 'gravidade' => 'baixa'])->assertCreated();
        $dados = $this->entrar()->getJson(self::URL."/veiculo/{$this->veiculo->id}")->assertOk()->assertJsonPath('modelo', null)->json('defeitos');
        $this->assertEqualsCanonicalizing($ids, array_column($dados, 'id'));

        $pagina = $this->entrar()->get(self::URL.'?ordem=recentes&abrir='.$ids[0])->assertOk();
        $pagina->assertInertia(fn ($p) => $p->where('pedido.id', $ids[0])->where('defeitos.data', fn ($l) => ! collect($l)->pluck('id')->contains($ids[0]))->etc());
        $this->entrar()->get(self::URL)->assertInertia(fn ($p) => $p->where('pedido', null)->etc());

        $leitor = $this->criarUsuario($this->empresa);
        $this->comContexto($leitor, $this->empresa)->getJson(self::URL."/veiculo/{$this->veiculo->id}")->assertForbidden();
    }

    // ---------------------------------------------------------------------

    private function entrar()
    {
        return $this->comContexto($this->gestor, $this->empresa);
    }

    private function doApp(string $uuid): int
    {
        return $this->entrar()->postJson(self::APP, ['client_uuid' => $uuid, 'veiculo_id' => $this->veiculo->id, 'tipo' => 'Vazamento', 'descricao' => 'Óleo', 'gravidade' => 'alta'])->assertCreated()->json('data.id');
    }

    private function jpeg(int $tom): string
    {
        $img = imagecreatetruecolor(20, 10);
        imagefill($img, 0, 0, imagecolorallocate($img, $tom * 20, 40, 90));
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    private function dataUrl(int $tom): string
    {
        return 'data:image/jpeg;base64,'.base64_encode($this->jpeg($tom));
    }

    private function arquivo(int $tom): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.jpg', $this->jpeg($tom));
    }

    private function liberar(User $usuario, Company $empresa, array $habilidades = self::TODAS_AS_HABILIDADES): void
    {
        $modulo = Module::firstOrCreate(['slug' => 'frota.defeitos-3d'], ['name' => 'Defeitos 3D', 'route_name' => 'admin.frota.defeitos-3d.index', 'is_active' => true]);
        $usuario->modulePermissions()->create(['company_id' => $empresa->id, 'module_id' => $modulo->id] + collect($habilidades)->mapWithKeys(fn ($h) => ["can_$h" => true])->all());
    }
}
