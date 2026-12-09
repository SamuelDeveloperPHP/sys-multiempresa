<?php

namespace Tests\Feature\Isolamento;

use App\Models\AnexoFuncionario;
use App\Models\Estoque\Inventario;
use App\Models\Estoque\InventarioItem;
use App\Models\Frota\Veiculo;
use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Frota\VeiculoDocLegal;
use App\Models\Frota\VeiculoDocTecnico;
use App\Models\Frota\VeiculoIpva;
use App\Models\Frota\VeiculoManutencao;
use App\Models\Frota\VeiculoPreventivaItemRealizada;
use App\Models\Frota\VeiculoQuilometragem;
use App\Models\Frota\VeiculoSeguro;
use App\Models\Funcionario;
use App\Models\Module;
use App\Models\ModulePermission;
use App\Models\User;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

/**
 * Pontos que a varredura automática não alcança: telas que recebem um id "solto"
 * (sem o Laravel carregar o registro pela empresa), arquivos, tabelas filhas sem
 * company_id e o filtro automático quando não há empresa na sessão.
 *
 * Cada teste faz também a prova contrária com a própria empresa, para mostrar que a
 * tela funciona e que a recusa vem do isolamento.
 */
class PontosSensiveisEntreEmpresasTest extends IsolamentoTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    /** PNG de 1x1 pixel. */
    private const PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\rIDATx\x9cc\xf8\x0f\0\0\x01\x01\0\x05\x18\xd8N\0\0\0\0IEND\xaeB`\x82";

    /** tipo do anexo => [model, coluna do veículo, coluna do arquivo] */
    private const ANEXOS_DE_VEICULO = [
        'manutencao' => [VeiculoManutencao::class, 'veiculo_id', 'arquivo'],
        'os-preventiva' => [VeiculoPreventivaItemRealizada::class, 'id_veiculo', 'arquivo'],
        'ipva' => [VeiculoIpva::class, 'veiculo_id', 'nome_anexo_ipva'],
        'seguro' => [VeiculoSeguro::class, 'veiculo_id', 'arquivo'],
        'doc-legal' => [VeiculoDocLegal::class, 'id_veiculo', 'arquivo'],
        'doc-tecnico' => [VeiculoDocTecnico::class, 'id_veiculo', 'arquivo'],
    ];

    public function test_documentos_e_anexos_de_veiculo_de_outra_empresa_nao_abrem(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->concederPermissao($usuarioA, $empresaA, 'admin.frota.anexos.view', self::TODAS_AS_HABILIDADES);
        $veiculoA = $this->criarVeiculo($empresaA);
        $veiculoB = $this->criarVeiculo($empresaB);

        foreach (self::ANEXOS_DE_VEICULO as $tipo => [$classe, $colunaVeiculo, $colunaArquivo]) {
            $anexoA = $this->anexoDeVeiculo($classe, $empresaA, $veiculoA, $colunaVeiculo, $colunaArquivo);
            $anexoB = $this->anexoDeVeiculo($classe, $empresaB, $veiculoB, $colunaVeiculo, $colunaArquivo);

            $this->comContexto($usuarioA, $empresaA)
                ->get("/admin/frota/anexos/{$tipo}/{$anexoA->getKey()}")
                ->assertOk();

            $this->comContexto($usuarioA, $empresaA)
                ->get("/admin/frota/anexos/{$tipo}/{$anexoB->getKey()}")
                ->assertNotFound();
        }
    }

    public function test_medicao_de_outra_empresa_nao_e_alterada_nem_pelo_veiculo_da_propria_empresa(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->concederPermissao($usuarioA, $empresaA, 'admin.frota.veiculos.medicoes.update', self::TODAS_AS_HABILIDADES);
        $veiculoA = $this->criarVeiculo($empresaA, ['tipo_km' => true, 'tipo_hr' => false]);

        $medicaoA = $this->criarRegistro(VeiculoQuilometragem::class, $empresaA, ['veiculo_id' => $veiculoA->id, 'quilometragem_nova' => 100]);
        // Registro da empresa B "pendurado" no veículo da empresa A: nem assim pode ser alterado.
        $medicaoB = $this->criarRegistro(VeiculoQuilometragem::class, $empresaB, ['veiculo_id' => $veiculoA->id, 'quilometragem_nova' => 100]);
        $dados = ['data' => now()->toDateString(), 'novo' => 999];

        $this->comContexto($usuarioA, $empresaA)
            ->put("/admin/frota/veiculos/{$veiculoA->id}/medicoes/{$medicaoA->id}", $dados)
            ->assertRedirect();
        $this->assertEquals(999, $medicaoA->fresh()->quilometragem_nova);

        $this->comContexto($usuarioA, $empresaA)
            ->put("/admin/frota/veiculos/{$veiculoA->id}/medicoes/{$medicaoB->id}", $dados)
            ->assertNotFound();
        $this->assertEquals(100, VeiculoQuilometragem::withoutGlobalScopes()->find($medicaoB->id)->quilometragem_nova);
    }

    public function test_documento_de_funcionario_de_outra_empresa_nao_e_excluido(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->concederPermissao($usuarioA, $empresaA, 'admin.funcionarios.excluir_documento', self::TODAS_AS_HABILIDADES);
        $this->permissaoPorSlug($usuarioA, $empresaA, 'funcionarios');

        $anexoA = $this->anexoDeFuncionario($empresaA);
        $anexoB = $this->anexoDeFuncionario($empresaB);

        $this->comContexto($usuarioA, $empresaA)->delete("/admin/funcionarios/documentos/{$anexoA->id}");
        $this->assertNull(AnexoFuncionario::find($anexoA->id), 'Prova contrária: o documento da própria empresa deveria ser excluído.');

        $this->comContexto($usuarioA, $empresaA)->delete("/admin/funcionarios/documentos/{$anexoB->id}");
        $this->assertNotNull(AnexoFuncionario::find($anexoB->id), 'O documento de funcionário da empresa B foi excluído.');
    }

    public function test_item_de_inventario_de_outra_empresa_nao_e_alterado(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->concederPermissao($usuarioA, $empresaA, 'admin.estoque.inventarios.itens.update', self::TODAS_AS_HABILIDADES);

        $inventarioA = $this->criarRegistro(Inventario::class, $empresaA, ['status' => Inventario::STATUS_ABERTO, 'obra_id' => $this->filial($empresaA)]);
        $itemA = $this->criarRegistro(InventarioItem::class, $empresaA, ['inventario_id' => $inventarioA->id, 'saldo_contado' => 0]);
        $inventarioB = $this->criarRegistro(Inventario::class, $empresaB, ['status' => Inventario::STATUS_ABERTO, 'obra_id' => $this->filial($empresaB)]);
        $itemB = $this->criarRegistro(InventarioItem::class, $empresaB, ['inventario_id' => $inventarioB->id, 'saldo_contado' => 0]);

        $this->comContexto($usuarioA, $empresaA)
            ->put("/admin/estoque/inventarios/{$inventarioA->id}/itens/{$itemA->id}", ['saldo_contado' => 7]);
        $this->assertEquals(7, $itemA->fresh()->saldo_contado, 'Prova contrária: o item da própria empresa deveria ser alterado.');

        // Inventário da própria empresa com item da empresa B.
        $this->comContexto($usuarioA, $empresaA)
            ->put("/admin/estoque/inventarios/{$inventarioA->id}/itens/{$itemB->id}", ['saldo_contado' => 7])
            ->assertNotFound();
        $this->assertEquals(0, $itemB->fresh()->saldo_contado);
    }

    public function test_foto_do_app_de_outra_empresa_nao_abre(): void
    {
        Storage::fake('local');
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas();
        $this->concederPermissao($usuarioA, $empresaA, 'frota.evidencia', self::TODAS_AS_HABILIDADES);
        $this->permissaoPorSlug($usuarioA, $empresaA, 'frota.abastecimentos');

        $fotos = [];
        foreach ([$empresaA, $empresaB] as $empresa) {
            $fotos[$empresa->id] = 'priv-'.\Illuminate\Support\Str::uuid().'.png';
            $this->criarRegistro(VeiculoAbastecimento::class, $empresa, [
                'veiculo_id' => $this->criarVeiculo($empresa)->id, 'arquivo_app' => $fotos[$empresa->id], 'id_obra' => null,
            ]);
            Storage::disk('local')->put("empresas/{$empresa->id}/uploads/aplicativo/abastecimentos/{$fotos[$empresa->id]}", self::PNG);
        }

        $this->comContexto($usuarioA, $empresaA)
            ->get("/evidencias-frota/abastecimentos/{$fotos[$empresaA->id]}")
            ->assertOk();

        $this->comContexto($usuarioA, $empresaA)
            ->get("/evidencias-frota/abastecimentos/{$fotos[$empresaB->id]}")
            ->assertNotFound();

        // Mesmo que a empresa A tenha um registro apontando para o nome da foto da empresa B,
        // o arquivo é procurado só na pasta da empresa A.
        $this->criarRegistro(VeiculoAbastecimento::class, $empresaA, [
            'veiculo_id' => $this->criarVeiculo($empresaA)->id, 'arquivo_app' => $fotos[$empresaB->id], 'id_obra' => null,
        ]);
        $this->comContexto($usuarioA, $empresaA)
            ->get("/evidencias-frota/abastecimentos/{$fotos[$empresaB->id]}")
            ->assertNotFound();
    }

    public function test_master_sem_empresa_selecionada_ve_todas_as_empresas(): void
    {
        [$empresaA, , $empresaB] = $this->duasEmpresas();
        $this->criarVeiculo($empresaA);
        $this->criarVeiculo($empresaB);
        $master = User::factory()->create(['type' => 'super_admin']);

        $this->actingAs($master);
        Session::forget('current_company_id');

        $this->assertSame(2, $this->comoNoNavegador(fn () => Veiculo::query()->count()));
    }

    public function test_usuario_comum_sem_empresa_selecionada_nao_ve_nada(): void
    {
        [$empresaA, $usuarioA, $empresaB] = $this->duasEmpresas('manager');
        $this->criarVeiculo($empresaA);
        $this->criarVeiculo($empresaB);

        $this->actingAs($usuarioA);
        Session::forget('current_company_id');

        $this->assertSame(0, $this->comoNoNavegador(fn () => Veiculo::query()->count()),
            'Usuário comum sem empresa viu veículos de todas as empresas.');
    }

    public function test_visitante_sem_login_nao_ve_nada(): void
    {
        [$empresaA, , $empresaB] = $this->duasEmpresas();
        $this->criarVeiculo($empresaA);
        $this->criarVeiculo($empresaB);

        Session::forget('current_company_id');

        $this->assertSame(0, $this->comoNoNavegador(fn () => Veiculo::query()->count()));
    }

    public function test_comando_sem_empresa_ve_todas_as_empresas(): void
    {
        // Comandos e filas rodam fora de qualquer empresa (relatórios, importações, limpeza).
        [$empresaA, , $empresaB] = $this->duasEmpresas();
        $this->criarVeiculo($empresaA);
        $this->criarVeiculo($empresaB);

        Session::forget('current_company_id');

        $this->assertSame(2, Veiculo::query()->count());
    }

    public function test_pagina_publica_do_cracha_esta_desativada(): void
    {
        // Desativada em routes/web.php: o id sequencial deixava qualquer pessoa, sem login,
        // listar os funcionários de todas as empresas. Só reativar com código não sequencial.
        [, , $empresaB] = $this->duasEmpresas();
        $funcionario = $this->criarRegistro(Funcionario::class, $empresaB, ['status' => 'Ativo', 'nome' => 'Funcionário da B']);

        $this->get("/detalhes/funcionario/{$funcionario->id}")
            ->assertNotFound()
            ->assertDontSee('Funcionário da B');
    }

    // ---------------------------------------------------------------------

    private function anexoDeVeiculo(string $classe, $empresa, Veiculo $veiculo, string $colunaVeiculo, string $colunaArquivo)
    {
        $caminho = "public/uploads/veiculos/{$veiculo->id}/doc-".uniqid().'.pdf';
        Storage::disk('local')->put($caminho, self::PDF);

        return $this->criarRegistro($classe, $empresa, [$colunaVeiculo => $veiculo->id, $colunaArquivo => $caminho]);
    }

    private function anexoDeFuncionario($empresa): AnexoFuncionario
    {
        $funcionario = $this->criarRegistro(Funcionario::class, $empresa);

        return $this->criarRegistro(AnexoFuncionario::class, $empresa, ['id_funcionario' => $funcionario->id]);
    }

    private function filial($empresa): int
    {
        return \App\Models\Obra::withoutGlobalScopes()->create([
            'company_id' => $empresa->id, 'nome_fantasia' => 'Filial '.$empresa->name,
        ])->id;
    }

    /** Permissão num módulo identificado pelo slug (usado pelas regras internas dos controllers). */
    private function permissaoPorSlug(User $usuario, $empresa, string $slug): void
    {
        $modulo = Module::create(['name' => $slug, 'slug' => $slug, 'route_name' => "slug.{$slug}", 'is_active' => true, 'show_in_menu' => false]);
        ModulePermission::withoutGlobalScopes()->create([
            'company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id,
            'can_list' => true, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true,
        ]);
    }
}
