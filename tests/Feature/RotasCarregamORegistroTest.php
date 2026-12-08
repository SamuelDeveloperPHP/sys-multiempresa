<?php

namespace Tests\Feature;

use App\Models\Estoque\Devolucao;
use App\Models\Estoque\Requisicao;
use App\Models\Fornecedor;
use App\Models\Frota\VeiculoChecklist;
use App\Models\Frota\VeiculoChecklistItem;
use App\Models\Obra;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\Feature\Isolamento\IsolamentoTestCase;

/**
 * Quando o nome do parâmetro na rota não bate com o do controller
 * (ex.: rota {fornecedore} e controller $fornecedor), o Laravel não carrega
 * o registro: entrega um model vazio. A tela diz "removido" e nada acontece.
 */
class RotasCarregamORegistroTest extends IsolamentoTestCase
{
    public function test_todo_model_recebido_pelo_controller_vem_da_rota(): void
    {
        $vazios = [];

        foreach (app('router')->getRoutes()->getRoutes() as $rota) {
            $acao = $rota->getAction('uses');
            if (! is_string($acao) || ! str_contains($acao, '@')) {
                continue;
            }
            [$controller, $metodo] = explode('@', $acao);
            if (! method_exists($controller, $metodo)) {
                continue;
            }

            foreach ((new ReflectionMethod($controller, $metodo))->getParameters() as $p) {
                $tipo = $p->getType();
                if (! $tipo instanceof ReflectionNamedType || ! is_subclass_of($tipo->getName(), UrlRoutable::class)) {
                    continue;
                }
                $nomes = [$p->getName(), Str::snake($p->getName())];
                if (array_intersect($nomes, $rota->parameterNames()) === []) {
                    $vazios[] = '/'.$rota->uri()." [{$rota->getName()}] não tem {{$p->getName()}}; parâmetros da rota: "
                        .implode(', ', $rota->parameterNames());
                }
            }
        }

        $this->assertSame([], $vazios,
            "Controllers que recebem um model que a rota não carrega (chega vazio). "
            ."Use ->parameters([...]) no Route::resource ou renomeie o parâmetro:\n- ".implode("\n- ", $vazios));
    }

    public function test_fornecedor_e_editado_e_excluido(): void
    {
        [$empresa, $usuario] = $this->duasEmpresas();
        foreach (['admin.fornecedores.update', 'admin.fornecedores.destroy'] as $rota) {
            $this->concederPermissao($usuario, $empresa, $rota, self::TODAS_AS_HABILIDADES);
        }
        $fornecedor = $this->criarRegistro(Fornecedor::class, $empresa, ['nome_fantasia' => 'Antigo']);

        $this->comContexto($usuario, $empresa)
            ->put("/admin/fornecedores/{$fornecedor->id}", ['nome_fantasia' => 'Novo nome'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Novo nome', $fornecedor->fresh()->nome_fantasia);

        $this->comContexto($usuario, $empresa)->delete("/admin/fornecedores/{$fornecedor->id}");
        $this->assertSoftDeleted($fornecedor);
    }

    public function test_item_de_checklist_e_editado_e_excluido(): void
    {
        [$empresa, $usuario] = $this->duasEmpresas();
        foreach (['admin.frota.checklists.itens.update', 'admin.frota.checklists.itens.destroy'] as $rota) {
            $this->concederPermissao($usuario, $empresa, $rota, self::TODAS_AS_HABILIDADES);
        }
        $checklist = $this->criarRegistro(VeiculoChecklist::class, $empresa);
        $item = $this->criarRegistro(VeiculoChecklistItem::class, $empresa, ['id_checklist' => $checklist->id, 'nome_servico' => 'Antigo']);

        $this->comContexto($usuario, $empresa)
            ->put("/admin/frota/checklists/{$checklist->id}/itens/{$item->id}", ['nome_servico' => 'Conferir óleo'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Conferir óleo', $item->fresh()->nome_servico);

        $this->comContexto($usuario, $empresa)->delete("/admin/frota/checklists/{$checklist->id}/itens/{$item->id}");
        $this->assertSoftDeleted($item);
    }

    public function test_requisicao_abre_e_rascunho_e_excluido(): void
    {
        [$empresa, $usuario] = $this->duasEmpresas();
        foreach (['admin.estoque.requisicoes.show', 'admin.estoque.requisicoes.destroy'] as $rota) {
            $this->concederPermissao($usuario, $empresa, $rota, self::TODAS_AS_HABILIDADES);
        }
        $requisicao = $this->criarRegistro(Requisicao::class, $empresa, [
            'status' => Requisicao::STATUS_RASCUNHO, 'obra_origem_id' => $this->filial($empresa),
        ]);

        $this->comContexto($usuario, $empresa)
            ->get("/admin/estoque/requisicoes/{$requisicao->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('requisicao.id', $requisicao->id));

        $this->comContexto($usuario, $empresa)->delete("/admin/estoque/requisicoes/{$requisicao->id}");
        $this->assertSoftDeleted($requisicao);
    }

    public function test_devolucao_abre(): void
    {
        [$empresa, $usuario] = $this->duasEmpresas();
        $this->concederPermissao($usuario, $empresa, 'admin.estoque.devolucoes.show', self::TODAS_AS_HABILIDADES);
        $devolucao = $this->criarRegistro(Devolucao::class, $empresa, ['obra_id' => $this->filial($empresa)]);

        $this->comContexto($usuario, $empresa)
            ->get("/admin/estoque/devolucoes/{$devolucao->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('devolucao.id', $devolucao->id));
    }

    private function filial($empresa): int
    {
        return Obra::withoutGlobalScopes()->create([
            'company_id' => $empresa->id, 'nome_fantasia' => 'Filial '.$empresa->name,
        ])->id;
    }
}
