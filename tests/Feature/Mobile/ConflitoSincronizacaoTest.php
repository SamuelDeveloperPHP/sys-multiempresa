<?php

namespace Tests\Feature\Mobile;

use App\Models\Frota\VeiculoAbastecimento;
use App\Models\Frota\VeiculoChecklistServico;
use App\Models\Frota\VeiculoDiarioBordo;
use Illuminate\Support\Facades\Storage;

/** O registro mudou no servidor entre o app baixá-lo e a edição do motorista chegar. */
class ConflitoSincronizacaoTest extends MobileTestCase
{
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private array $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = $this->cenarioBase();
    }

    private function api(string $metodo, string $url, array $dados = [])
    {
        return $this->comContexto($this->c['user'], $this->c['company'])->json($metodo, '/api/mobile'.$url, $dados);
    }

    /** Registro como o app o tem depois de baixar a lista. */
    private function baixar(string $lista, int $id): array
    {
        return collect($this->api('GET', $lista)->assertOk()->json('data'))->firstWhere('id', $id);
    }

    private function abastecimento(): array
    {
        $id = $this->api('POST', '/abastecimentos', [
            'veiculo_id' => $this->c['veiculo']->id, 'data' => '2026-12-20 10:32:45', 'fornecedor' => 'Posto Sul',
            'combustivel' => 'Diesel S10', 'quantidade' => 50, 'valor_do_litro' => 6, 'valor_total' => 300, 'km_atual' => 1000,
        ])->assertCreated()->json('data.id');

        return $this->baixar('/abastecimentos', $id);
    }

    /** O formulário do app manda o registro inteiro, sem os segundos da data. */
    private function formulario(array $base, array $mudancas): array
    {
        return array_merge([
            'data' => substr($base['data'], 0, 16), 'fornecedor' => $base['fornecedor'], 'combustivel' => $base['combustivel'],
            'quantidade' => $base['quantidade'], 'valor_do_litro' => $base['valor_do_litro'], 'valor_total' => $base['valor_total'],
            'km_atual' => (float) $base['km_atual'], 'hr_atual' => null, 'observacao' => null,
        ], $mudancas, ['_base' => $base]);
    }

    public function test_sem_mudanca_no_servidor_grava_normalmente(): void
    {
        $base = $this->abastecimento();
        $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['fornecedor' => 'Posto Norte', 'km_atual' => 1010]))
            ->assertOk()->assertJsonPath('data.fornecedor', 'Posto Norte');
        $this->assertEquals(1010, VeiculoAbastecimento::find($base['id'])->km_atual);
    }

    public function test_campos_diferentes_se_somam(): void
    {
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['fornecedor' => 'Posto Matriz', 'data_abastecimento' => '2026-12-21 08:00:00']);

        $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['km_atual' => 1234]))->assertOk();

        $gravado = VeiculoAbastecimento::find($base['id']);
        $this->assertSame('Posto Matriz', $gravado->fornecedor);
        $this->assertSame('2026-12-21 08:00:00', $gravado->data_abastecimento->toDateTimeString());
        $this->assertEquals(1234, $gravado->km_atual);
    }

    public function test_mesmo_campo_vira_conflito_e_nada_e_gravado(): void
    {
        $base = $this->abastecimento();
        $gestor = $this->criarUsuario($this->c['company'], 'admin');
        $gestor->forceFill(['name' => 'Carla Gestora'])->save();
        VeiculoAbastecimento::find($base['id'])->update(['fornecedor' => 'Posto Matriz', 'user_edit' => $gestor->email]);

        $resposta = $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['fornecedor' => 'Posto Norte', 'km_atual' => 1234]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'conflito')
            ->assertJsonCount(1, 'data.campos')
            ->assertJsonPath('data.campos.0.campo', 'fornecedor')
            ->assertJsonPath('data.campos.0.meu', 'Posto Norte')
            ->assertJsonPath('data.campos.0.servidor', 'Posto Matriz')
            ->assertJsonPath('data.alterado_por', 'Carla Gestora')
            ->assertJsonPath('data.por_voce', false)
            ->assertJsonPath('data.registro.fornecedor', 'Posto Matriz');
        $this->assertStringNotContainsString($gestor->email, $resposta->getContent());
        $this->assertEquals(1000, VeiculoAbastecimento::find($base['id'])->km_atual);

        // Decidiu pelo seu: o novo envio parte do registro que ele acabou de ver.
        $registro = $resposta->json('data.registro');
        $this->api('PUT', "/abastecimentos/{$base['id']}", ['_resolvido' => true] + $this->formulario($registro, ['fornecedor' => 'Posto Norte', 'km_atual' => 1234]))->assertOk();
        $gravado = VeiculoAbastecimento::find($base['id']);
        $this->assertSame('Posto Norte', $gravado->fornecedor);
        $this->assertEquals(1234, $gravado->km_atual);
        $this->assertDatabaseHas('audit_logs', ['action' => 'conflito_sincronizacao_resolvido', 'model_id' => $base['id'], 'user_id' => $this->c['user']->id]);
    }

    public function test_mudou_de_novo_enquanto_decidia_volta_a_perguntar(): void
    {
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['fornecedor' => 'Posto A']);
        $registro = $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['fornecedor' => 'Meu posto']))->assertStatus(409)->json('data.registro');
        VeiculoAbastecimento::find($base['id'])->update(['fornecedor' => 'Posto B']);

        $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($registro, ['fornecedor' => 'Meu posto']))
            ->assertStatus(409)->assertJsonPath('data.campos.0.servidor', 'Posto B');
    }

    public function test_quantidade_preco_e_total_sao_decididos_juntos(): void
    {
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['valor_do_litro' => 5, 'valor_total' => 250]);

        $campos = $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['quantidade' => 60, 'valor_total' => 360]))
            ->assertStatus(409)->json('data.campos');
        $this->assertSame(['quantidade', 'valor_do_litro', 'valor_total'], array_column($campos, 'campo'));
        $this->assertSame(['valor'], array_values(array_unique(array_column($campos, 'grupo'))));
    }

    public function test_mesma_mudanca_nos_dois_lados_nao_e_conflito(): void
    {
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['fornecedor' => 'Posto Norte']);
        $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['fornecedor' => ' Posto Norte ']))->assertOk();
    }

    public function test_app_antigo_sem_base_continua_gravando(): void
    {
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['fornecedor' => 'Posto Matriz']);
        $this->api('PUT', "/abastecimentos/{$base['id']}", ['fornecedor' => 'Posto Norte'])->assertOk();
        $this->assertSame('Posto Norte', VeiculoAbastecimento::find($base['id'])->fornecedor);
    }

    public function test_foto_nova_sobre_foto_trocada_e_conflito(): void
    {
        Storage::fake('local');
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['arquivo_servidor' => '/evidencias-frota/abastecimentos/outra.png']);

        $this->api('PUT', "/abastecimentos/{$base['id']}", ['arquivo_app_data_url' => self::PNG, '_base' => $base])
            ->assertStatus(409)->assertJsonPath('data.campos.0.tipo', 'foto')->assertJsonPath('data.campos.0.chaves', ['arquivo_app_data_url']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_excluir_registro_que_mudou_pede_confirmacao(): void
    {
        $base = $this->abastecimento();
        VeiculoAbastecimento::find($base['id'])->update(['valor_total' => 310]);

        $resposta = $this->api('DELETE', "/abastecimentos/{$base['id']}", ['_base' => $base])
            ->assertStatus(409)->assertJsonPath('data.campos.0.campo', 'valor_total');
        $this->assertEquals([300, 310], [$resposta->json('data.campos.0.meu'), $resposta->json('data.campos.0.servidor')]);
        $this->assertNotSoftDeleted('veiculo_abastecimentos', ['id' => $base['id']]);

        $this->api('DELETE', "/abastecimentos/{$base['id']}", ['_base' => $resposta->json('data.registro'), '_resolvido' => true])->assertOk();
        $this->assertSoftDeleted('veiculo_abastecimentos', ['id' => $base['id']]);
    }

    public function test_exclusao_sem_mudanca_e_editar_registro_excluido(): void
    {
        $base = $this->abastecimento();
        $this->api('DELETE', "/abastecimentos/{$base['id']}", ['_base' => $base])->assertOk();
        $this->api('PUT', "/abastecimentos/{$base['id']}", $this->formulario($base, ['km_atual' => 5]))
            ->assertNotFound()->assertJsonPath('message', 'Este registro foi excluído do sistema depois que você o baixou.');
    }

    private function diario(array $extra = []): array
    {
        $id = $this->api('POST', '/diario-bordo', $extra + [
            'veiculo_id' => $this->c['veiculo']->id, 'data' => '2026-12-20 07:00:00', 'horario_inicial' => '2026-12-20 07:00:00',
            'descricao' => 'Entrega na obra', 'km_inicial' => 100,
        ])->assertCreated()->json('data.id');

        return $this->baixar('/diario-bordo', $id);
    }

    public function test_fechar_diario_que_o_painel_corrigiu_soma_as_mudancas(): void
    {
        $base = $this->diario();
        VeiculoDiarioBordo::find($base['id'])->update(['descricao_atividade' => 'Entrega na obra 12']);

        $this->api('PUT', "/diario-bordo/{$base['id']}", [
            'ciclo_status' => 'FECHADO', 'horario_final' => '2026-12-20 17:00:00', 'horas_trabalhadas_minutos' => 600,
            'km_final' => 180, 'observacao_fechamento' => '', '_base' => $base,
        ])->assertOk()->assertJsonPath('data.ciclo_status', 'FECHADO');
        $this->assertSame('Entrega na obra 12', VeiculoDiarioBordo::find($base['id'])->descricao_atividade);
    }

    public function test_diario_encerrado_pelo_painel_nao_conflita_com_o_fechamento_do_app(): void
    {
        $base = $this->diario();
        VeiculoDiarioBordo::find($base['id'])->update(['ciclo_status' => 'ENCERRADO']);
        $this->api('PUT', "/diario-bordo/{$base['id']}", [
            'ciclo_status' => 'FECHADO', 'horario_final' => '2026-12-20 17:00:00', 'km_final' => 180, '_base' => $base,
        ])->assertOk();
        $this->assertEquals(180, VeiculoDiarioBordo::find($base['id'])->km_atual);
    }

    public function test_editar_texto_nao_fecha_diario_reaberto_no_painel(): void
    {
        $base = $this->diario();
        $this->api('PUT', "/diario-bordo/{$base['id']}", ['ciclo_status' => 'FECHADO', 'horario_final' => '2026-12-20 17:00:00', 'km_final' => 180])->assertOk();
        $base = $this->baixar('/diario-bordo', $base['id']);
        VeiculoDiarioBordo::find($base['id'])->update(['ciclo_status' => 'ABERTO']);

        // A tela de edição manda o registro inteiro, inclusive a descrição antiga pelo outro nome.
        $this->api('PUT', "/diario-bordo/{$base['id']}", ['descricao' => 'Entrega e coleta', '_base' => $base] + $base)->assertOk();
        $gravado = VeiculoDiarioBordo::find($base['id']);
        $this->assertSame('ABERTO', $gravado->ciclo_status);
        $this->assertSame('Entrega e coleta', $gravado->descricao_atividade);
    }

    public function test_descricao_mudada_no_painel_nao_volta_pela_chave_antiga(): void
    {
        $base = $this->diario();
        VeiculoDiarioBordo::find($base['id'])->update(['descricao_atividade' => 'Corrigida no painel']);
        $this->api('PUT', "/diario-bordo/{$base['id']}", ['km_inicial' => 105, '_base' => $base] + $base)->assertOk();
        $this->assertSame('Corrigida no painel', VeiculoDiarioBordo::find($base['id'])->descricao_atividade);

        $this->api('PUT', "/diario-bordo/{$base['id']}", ['descricao' => 'Minha versão', '_base' => $base] + $base)
            ->assertStatus(409)->assertJsonPath('data.campos.0.chaves', ['descricao', 'descricao_atividade']);
    }

    private function checklist(): array
    {
        $segundo = \App\Models\Frota\VeiculoChecklistItem::forceCreate([
            'company_id' => $this->c['company']->id, 'id_checklist' => $this->c['checklist']->id,
            'id_veiculo' => $this->c['veiculo']->id, 'nome_servico' => 'Pneus', 'situacao' => 'Ativo',
        ]);
        $id = $this->api('POST', '/checklist-servicos', [
            'veiculo_id' => $this->c['veiculo']->id, 'checklist_id' => $this->c['checklist']->id, 'data' => '2026-12-20 07:00:00',
            'respostas' => [
                ['item_id' => $this->c['item']->id, 'ok' => true],
                ['item_id' => $segundo->id, 'ok' => false, 'obs' => 'Careca'],
            ],
        ])->assertCreated()->json('data.id');

        return $this->baixar('/checklist-servicos', $id);
    }

    public function test_checklist_compara_item_por_item(): void
    {
        $base = $this->checklist();
        $rec = VeiculoChecklistServico::find($base['id']);
        $noServidor = $rec->respostas;
        $noServidor[1]['obs'] = 'Careca, dianteiro direito';
        $rec->update(['respostas' => $noServidor]);

        // Mudei o primeiro item; o segundo mudou no servidor: ficam as duas mudanças.
        $minhas = $base['respostas'];
        $minhas[0]['ok'] = false;
        $minhas[0]['obs'] = 'Queimado';
        $atual = $this->api('PUT', "/checklist-servicos/{$base['id']}", ['respostas' => $minhas, 'observacao_geral' => '', '_base' => $base])
            ->assertOk()->json('data.respostas');
        $this->assertSame(['Queimado', 'Careca, dianteiro direito'], array_column($atual, 'obs'));

        // Agora o mesmo item, dos dois lados.
        $minhas = $base['respostas'];
        $minhas[1]['obs'] = 'Trocado';
        $this->api('PUT', "/checklist-servicos/{$base['id']}", ['respostas' => $minhas, '_base' => $base])
            ->assertStatus(409)
            ->assertJsonCount(1, 'data.campos')
            ->assertJsonPath('data.campos.0.rotulo', 'Pneus')
            ->assertJsonPath('data.campos.0.meu.obs', 'Trocado')
            ->assertJsonPath('data.campos.0.servidor.obs', 'Careca, dianteiro direito');
    }

    public function test_base_malformada_nao_derruba_nem_abre_registro_alheio(): void
    {
        $base = $this->abastecimento();
        $this->api('PUT', "/abastecimentos/{$base['id']}", ['fornecedor' => 'X', '_base' => ['fornecedor' => ['a' => 1], 'respostas' => 'x', 'data' => null]])->assertStatus(409);
        $this->api('PUT', "/abastecimentos/{$base['id']}", ['fornecedor' => 'X', '_base' => 'texto'])->assertOk();

        $outra = $this->criarEmpresa('Outra');
        $veiculo = $this->criarVeiculo($outra, 'OUT-1');
        $alheio = VeiculoAbastecimento::withoutGlobalScopes()->forceCreate(['company_id' => $outra->id, 'veiculo_id' => $veiculo->id, 'user_create' => 'x@y.test', 'fornecedor' => 'Segredo', 'quantidade' => 1]);
        $r = $this->api('PUT', "/abastecimentos/{$alheio->id}", ['fornecedor' => 'X', '_base' => ['fornecedor' => 'outro']]);
        $this->assertContains($r->status(), [403, 404]);
        $this->assertStringNotContainsString('Segredo', $r->getContent());
    }
}
