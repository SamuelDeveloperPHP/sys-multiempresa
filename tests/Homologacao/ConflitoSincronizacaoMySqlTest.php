<?php

namespace Tests\Homologacao;

use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Frota\VeiculoChecklist;
use App\Models\Frota\VeiculoChecklistItem;
use App\Models\Frota\VeiculoDiarioBordo;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Frota\AdminFrotaTestCase;

/** A comparação depende de como o banco devolve decimais e datas: aqui, com as tabelas reais. */
class ConflitoSincronizacaoMySqlTest extends AdminFrotaTestCase
{
    public function test_edicao_do_app_e_comparada_com_os_tipos_reais(): void
    {
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $empresa = $this->criarEmpresa();
        $motorista = $this->criarUsuario($empresa, 'motorista');
        $gestor = $this->criarUsuario($empresa, 'super_admin');
        $gestor->update(['name' => 'Carla Gestora']);
        $veiculo = $this->criarVeiculo($empresa);
        foreach (['abastecimentos', 'diario', 'checklist-execucoes'] as $modulo) {
            $this->concederPermissao($motorista, $empresa, "teste.$modulo", ['list', 'view', 'create', 'edit', 'delete'])
                ->module->update(['slug' => "frota.$modulo"]);
        }
        $api = fn (string $metodo, string $url, array $dados = []) => $this->comContexto($motorista, $empresa)->json($metodo, "/api/mobile$url", $dados);
        $baixar = fn (string $lista, int $id) => collect($api('GET', $lista)->assertOk()->json('data'))->firstWhere('id', $id);

        // Abastecimento: o formulário devolve tudo, só a data sem os segundos.
        $id = $api('POST', '/abastecimentos', ['veiculo_id' => $veiculo->id, 'data' => '2026-12-20 10:32:45', 'fornecedor' => 'Posto Sul',
            'combustivel' => 'Diesel', 'quantidade' => 45.57, 'valor_do_litro' => 6.1234, 'valor_total' => 279.04, 'km_atual' => 1000])->assertCreated()->json('data.id');
        $base = $baixar('/abastecimentos', $id);
        $formulario = fn (array $de, array $mudou) => array_merge(
            array_intersect_key($de, array_flip(['fornecedor', 'combustivel', 'quantidade', 'valor_do_litro', 'valor_total', 'km_atual'])),
            ['data' => substr($de['data'], 0, 16)], $mudou, ['_base' => $de]);
        VeiculoAbastecimento::findOrFail($id)->update(['valor_do_litro' => 6.1235, 'fornecedor' => 'Posto Matriz', 'data_abastecimento' => '2026-12-21 08:00:00', 'user_edit' => $gestor->email]);

        $api('PUT', "/abastecimentos/$id", $formulario($base, ['km_atual' => 1040]))->assertOk()
            ->assertJsonPath('data.fornecedor', 'Posto Matriz')->assertJsonPath('data.valor_do_litro', 6.1235);
        $this->assertDatabaseHas('veiculo_abastecimentos', ['id' => $id, 'km_atual' => 1040, 'data_abastecimento' => '2026-12-21 08:00:00']);

        VeiculoAbastecimento::findOrFail($id)->update(['fornecedor' => 'Posto Filial', 'user_edit' => $gestor->email]);
        $registro = $api('PUT', "/abastecimentos/$id", $formulario($base, ['fornecedor' => 'Meu posto']))->assertConflict()
            ->assertJsonPath('code', 'conflito')->assertJsonCount(1, 'data.campos')->assertJsonPath('data.alterado_por', 'Carla Gestora')->json('data.registro');
        $api('PUT', "/abastecimentos/$id", ['_resolvido' => true] + $formulario($registro, ['fornecedor' => 'Meu posto']))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'conflito_sincronizacao_resolvido', 'model_id' => $id]);
        $api('DELETE', "/abastecimentos/$id", ['_base' => $base])->assertConflict();
        $api('DELETE', "/abastecimentos/$id", ['_base' => $baixar('/abastecimentos', $id)])->assertOk();

        // Diário: a gestora corrige pela tela do painel enquanto o motorista fecha sem rede.
        $id = $api('POST', '/diario-bordo', ['veiculo_id' => $veiculo->id, 'data' => '2026-12-20 07:00:00', 'horario_inicial' => '2026-12-20 07:00:00',
            'descricao' => 'Entrega na obra', 'km_inicial' => 100])->assertCreated()->json('data.id');
        $base = $baixar('/diario-bordo', $id);
        $this->concederPermissao($gestor, $empresa, 'admin.frota.diario.index', ['list', 'view', 'edit']);
        $this->comContexto($gestor, $empresa)->put(route('admin.frota.diario.update', $id), ['descricao_atividade' => 'Entrega na obra 12'])->assertSessionHasNoErrors();
        $this->assertSame($gestor->email, VeiculoDiarioBordo::findOrFail($id)->user_edit);
        $fechar = ['ciclo_status' => 'FECHADO', 'horario_final' => '2026-12-20 17:00:00', 'horas_trabalhadas_minutos' => 600, 'km_final' => 180];
        $api('PUT', "/diario-bordo/$id", $fechar + ['_base' => $base])->assertOk()
            ->assertJsonPath('data.descricao', 'Entrega na obra 12')->assertJsonPath('data.ciclo_status', 'FECHADO');
        $api('PUT', "/diario-bordo/$id", ['descricao' => 'Outra', '_base' => $base] + $base)->assertConflict();

        // Checklist: sem mudança no servidor, reenviar o que baixou não pode acusar conflito.
        $modelo = VeiculoChecklist::create(['company_id' => $empresa->id, 'id_veiculo' => $veiculo->id, 'nome_checklist' => 'Diário', 'situacao' => 'Ativo']);
        $item = VeiculoChecklistItem::create(['company_id' => $empresa->id, 'id_checklist' => $modelo->id, 'id_veiculo' => $veiculo->id, 'nome_servico' => 'Pneus', 'situacao' => 'Ativo']);
        $id = $api('POST', '/checklist-servicos', ['veiculo_id' => $veiculo->id, 'checklist_id' => $modelo->id, 'data' => '2026-12-20 07:00:00',
            'respostas' => [['item_id' => $item->id, 'ok' => false, 'obs' => 'Careca']]])->assertCreated()->json('data.id');
        $base = $baixar('/checklist-servicos', $id);
        $api('PUT', "/checklist-servicos/$id", ['respostas' => $base['respostas'], 'observacao_geral' => 'Visto', '_base' => $base])->assertOk();
        $api('PUT', "/checklist-servicos/$id", ['respostas' => $base['respostas'], 'observacao_geral' => 'Outra', '_base' => $base])
            ->assertConflict()->assertJsonPath('data.campos.0.campo', 'observacao_geral')->assertJsonCount(1, 'data.campos');
    }
}
