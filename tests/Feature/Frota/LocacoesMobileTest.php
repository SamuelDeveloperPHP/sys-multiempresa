<?php

namespace Tests\Feature\Frota;

use App\Models\Company;
use App\Models\Frota\VeiculoLocacao;
use App\Models\Module;
use App\Models\ModulePermission;
use App\Models\Obra;
use App\Models\User;

/**
 * Locações no app de campo: cada locação é uma movimentação do veículo (origem
 * e destino), a mesma do painel. O app recebe as datas, os endereços e o nome
 * das filiais, e a lista do veículo abre (antes filtrava por uma coluna que não
 * existe e respondia 500).
 */
class LocacoesMobileTest extends AdminFrotaTestCase
{
    public function test_lista_do_veiculo_e_lista_geral_trazem_origem_destino_e_datas(): void
    {
        $empresa = $this->criarEmpresa();
        $outra = $this->criarEmpresa('Outra');
        $motorista = $this->criarUsuario($empresa, 'motorista');
        $this->permitir($motorista, $empresa, 'frota.locacoes', ['list']);

        $caminhao = $this->criarVeiculo($empresa);
        $outroCaminhao = $this->criarVeiculo($empresa);
        $deFora = $this->criarVeiculo($outra);
        $matriz = Obra::create(['company_id' => $empresa->id, 'nome_fantasia' => 'Matriz']);
        $obraNorte = Obra::create(['company_id' => $empresa->id, 'nome_fantasia' => 'Obra Norte']);

        $antiga = $this->movimentar($empresa, $caminhao, [
            'data_inicio' => '2026-10-01', 'data_fim' => '2026-10-20',
            'destino_endereco' => ['cidade' => 'Campinas', 'uf' => 'SP'],
        ]);
        $atual = $this->movimentar($empresa, $caminhao, [
            'id_obra' => $matriz->id, 'id_obraDestino' => $obraNorte->id,
            'data_inicio' => '2026-12-01', 'data_prevista' => '2026-12-20',
            'origem_endereco' => ['logradouro' => 'Rua A', 'cidade' => 'São Paulo', 'uf' => 'SP'],
            'destino_endereco' => ['logradouro' => 'Rodovia B', 'cidade' => 'Manaus', 'uf' => 'AM'],
        ]);
        $doOutro = $this->movimentar($empresa, $outroCaminhao, ['data_inicio' => '2026-11-15']);
        $this->movimentar($outra, $deFora, ['data_inicio' => '2026-12-02']);

        $linhas = $this->comContexto($motorista, $empresa)
            ->getJson("/api/mobile/veiculos/{$caminhao->id}/locacoes")
            ->assertOk()
            ->json('data');

        $this->assertSame([$atual->id, $antiga->id], array_column($linhas, 'id'), 'Mais recente primeiro.');

        // A coluna JSON do MySQL reordena as chaves do endereço; a tela lê por nome, então a ordem não importa.
        $linha = $linhas[0];
        foreach (['origem_endereco', 'destino_endereco'] as $campo) {
            ksort($linha[$campo]);
        }
        $this->assertSame([
            'id' => $atual->id,
            'veiculo_id' => $caminhao->id,
            'data_inicio' => '2026-12-01',
            'data_prevista' => '2026-12-20',
            'data_fim' => null,
            'origem_endereco' => ['cidade' => 'São Paulo', 'logradouro' => 'Rua A', 'uf' => 'SP'],
            'destino_endereco' => ['cidade' => 'Manaus', 'logradouro' => 'Rodovia B', 'uf' => 'AM'],
            'filial_origem' => 'Matriz',
            'filial_destino' => 'Obra Norte',
            'condutor' => null,
            'condutor_destino' => null,
        ], $linha);

        $geral = $this->comContexto($motorista, $empresa)->getJson('/api/mobile/locacoes')->assertOk()->json('data');
        $this->assertSame([$atual->id, $doOutro->id, $antiga->id], array_column($geral, 'id'), 'Só da empresa, mais recente primeiro.');

        $this->comContexto($motorista, $empresa)->getJson("/api/mobile/veiculos/{$deFora->id}/locacoes")->assertForbidden();
    }

    private function movimentar(Company $empresa, $veiculo, array $dados): VeiculoLocacao
    {
        return VeiculoLocacao::withoutGlobalScopes()->create([
            'company_id' => $empresa->id,
            'veiculo_id' => $veiculo->id,
        ] + $dados);
    }

    private function permitir(User $usuario, Company $empresa, string $slug, array $habilidades): void
    {
        $modulo = Module::where('slug', $slug)->first()
            ?? Module::create(['name' => $slug, 'slug' => $slug, 'route_name' => "slug.{$slug}", 'is_active' => true, 'show_in_menu' => false]);
        $permissao = ['company_id' => $empresa->id, 'user_id' => $usuario->id, 'module_id' => $modulo->id];
        foreach (['list', 'view', 'create', 'edit', 'delete'] as $habilidade) {
            $permissao["can_{$habilidade}"] = in_array($habilidade, $habilidades, true);
        }
        ModulePermission::withoutGlobalScopes()->create($permissao);
    }
}
