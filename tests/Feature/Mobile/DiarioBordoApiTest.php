<?php

namespace Tests\Feature\Mobile;

use App\Models\Frota\VeiculoChecklistServico;
use App\Models\Frota\VeiculoDiarioBordo;
use Illuminate\Support\Facades\Storage;

/**
 * Fluxo do Diário de Bordo mobile (ciclo ABERTURA → ENCERRAMENTO).
 *
 * Regressões cobertas (bugs de teste de campo):
 *  - create com 'descricao_atividade' (nome usado pelo PWA) caía em 422
 *    porque a validação só aceitava 'descricao';
 *  - encerramento perdia horario_final, horas_trabalhadas_minutos,
 *    observacao_fechamento e a foto (validação descartava os campos).
 */
class DiarioBordoApiTest extends MobileTestCase
{
    private const PNG_1X1 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function test_abertura_com_campos_do_app_nao_cai_em_422(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $c = $this->cenarioBase();

        $resp = $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'client_uuid'          => 'local_' . fake()->uuid(),
                'veiculo_id'           => $c['veiculo']->id,
                'data'                 => now()->toIso8601String(),
                'horario_inicial'      => now()->toIso8601String(),
                'ciclo_status'         => 'ABERTO',
                'descricao_atividade'  => 'Transporte de material para obra', // nome do PWA
                'km_inicial'           => 12000,
                'arquivo_app_data_url' => self::PNG_1X1,
            ]);

        $resp->assertStatus(201)->assertJsonPath('data.ciclo_status', 'ABERTO');

        $rec = VeiculoDiarioBordo::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('Transporte de material para obra', $rec->descricao_atividade);
        $this->assertNotNull($rec->horario_inicial, 'horario_inicial deve ser persistido');
        $this->assertStringContainsString('/evidencias-frota/diario_bordo/', (string) $rec->arquivo_servidor);
        Storage::disk('local')->assertExists('empresas/' . $c['company']->id . '/' . 'uploads/aplicativo/diario_bordo/' . $rec->arquivo_app);
    }

    public function test_responsavel_e_definido_pelo_servidor_e_imutavel_pelo_app(): void
    {
        $c = $this->cenarioBase();

        // Cliente tenta FORJAR outro responsável no create → servidor ignora
        $resp = $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'veiculo_id'          => $c['veiculo']->id,
                'data'                => now()->toIso8601String(),
                'descricao_atividade' => 'Turno normal de operação',
                'responsavel'         => 'Fulano Forjado',
            ]);
        $resp->assertStatus(201);
        $this->assertSame($c['user']->name, $resp->json('data.responsavel'));

        $rec = VeiculoDiarioBordo::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($c['user']->name, $rec->responsavel);

        // Tenta ALTERAR via update mobile → permanece o nome original
        $this->comContexto($c['user'], $c['company'])
            ->putJson("/api/mobile/diario-bordo/{$rec->id}", [
                'responsavel' => 'Outro Nome Qualquer',
                'observacao'  => 'apenas uma edição',
            ])
            ->assertOk();
        $this->assertSame($c['user']->name, $rec->fresh()->responsavel);
    }

    public function test_checklist_aberto_legado_nao_bloqueia_abertura_do_diario(): void
    {
        // Histórico intocado: registros de checklist com status_ciclo='ABERTO'
        // (do modelo antigo de ciclo) não travam mais o diário de bordo.
        $c = $this->cenarioBase();
        $veiculoB = $this->criarVeiculo($c['company'], 'VT-02');

        VeiculoChecklistServico::forceCreate([
            'company_id'   => $c['company']->id,
            'id_veiculo'   => $veiculoB->id,
            'id_checklist' => $c['checklist']->id,
            'status_ciclo' => 'ABERTO', // legado
            'id_user'      => $c['user']->id,
            'user_create'  => $c['user']->email,
        ]);

        $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'veiculo_id'          => $c['veiculo']->id,
                'data'                => now()->toIso8601String(),
                'ciclo_status'        => 'ABERTO',
                'descricao_atividade' => 'Turno com checklist legado aberto',
            ])
            ->assertStatus(201); // antes: 422 (bloqueio cruzado)
    }

    public function test_abertura_sem_descricao_retorna_422(): void
    {
        $c = $this->cenarioBase();

        $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'veiculo_id' => $c['veiculo']->id,
                'data'       => now()->toIso8601String(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['descricao']);
    }

    public function test_encerramento_persiste_horas_observacao_e_foto(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $c = $this->cenarioBase();

        $aberto = VeiculoDiarioBordo::forceCreate([
            'company_id'      => $c['company']->id,
            'id_veiculo'      => $c['veiculo']->id,
            'id_user'         => $c['user']->id,
            'ciclo_status'    => 'ABERTO',
            'data_cadastro'   => now()->subHours(8),
            'horario_inicial' => now()->subHours(8),
            'descricao_atividade' => 'Turno da manhã',
        ]);

        $resp = $this->comContexto($c['user'], $c['company'])
            ->putJson("/api/mobile/diario-bordo/{$aberto->id}", [
                'ciclo_status'                => 'FECHADO',
                'horario_final'               => now()->toIso8601String(),
                'horas_trabalhadas_minutos'   => 480,
                'km_final'                    => 12180,
                'observacao_fechamento'       => 'Sem intercorrências no turno',
                'arquivo_fechamento_data_url' => self::PNG_1X1,
            ]);

        $resp->assertOk()
            ->assertJsonPath('data.ciclo_status', 'FECHADO')
            ->assertJsonPath('data.horas_trabalhadas_minutos', 480);

        $rec = $aberto->fresh();
        $this->assertSame('FECHADO', $rec->ciclo_status);
        $this->assertNotNull($rec->horario_final, 'horario_final deve ser persistido');
        $this->assertSame(480, (int) $rec->horas_trabalhadas_minutos);
        $this->assertSame('Sem intercorrências no turno', $rec->descricao_encerramento);
        // Foto do fechamento em coluna própria — sem sobrescrever a da abertura
        $this->assertStringContainsString('/evidencias-frota/diario_bordo/', (string) $rec->arquivo_fechamento_servidor);
        Storage::disk('local')->assertExists('empresas/' . $c['company']->id . '/' . 'uploads/aplicativo/diario_bordo/' . $rec->arquivo_fechamento_app);
        $this->assertStringStartsWith('priv-', (string) $rec->arquivo_fechamento_app);
    }

    /**
     * Abrir E fechar sem internet: o syncQueue.localUpdate funde o fechamento
     * no CREATE da fila, e o diário chega ao servidor já FECHADO num único POST.
     * Antes, StoreDiarioBordoRequest descartava os campos do encerramento e o
     * registro nascia FECHADO sem horário final, tempo, observação e foto.
     */
    public function test_create_offline_ja_fechado_persiste_dados_do_encerramento(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $c = $this->cenarioBase();
        $inicio = now()->subHours(8);

        $resp = $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                // Payload do Create.jsx…
                'client_uuid'          => 'local_' . fake()->uuid(),
                'veiculo_id'           => $c['veiculo']->id,
                'data'                 => $inicio->toIso8601String(),
                'horario_inicial'      => $inicio->toIso8601String(),
                'descricao_atividade'  => 'Turno inteiro sem sinal',
                'km_inicial'           => 12000,
                'arquivo_app_data_url' => self::PNG_1X1,
                // …com o do Close.jsx fundido por cima
                'ciclo_status'                => 'FECHADO',
                'horario_final'               => now()->toIso8601String(),
                'horas_trabalhadas_minutos'   => 480,
                'km_final'                    => 12180,
                'observacao_fechamento'       => 'Fechado ainda offline',
                'arquivo_fechamento_data_url' => self::PNG_1X1,
            ]);

        $resp->assertStatus(201)
            ->assertJsonPath('data.ciclo_status', 'FECHADO')
            ->assertJsonPath('data.horas_trabalhadas_minutos', 480)
            ->assertJsonPath('data.observacao_fechamento', 'Fechado ainda offline');

        $rec = VeiculoDiarioBordo::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('FECHADO', $rec->ciclo_status);
        $this->assertNotNull($rec->horario_final, 'horario_final deve ser persistido');
        $this->assertSame(480, (int) $rec->horas_trabalhadas_minutos);
        $this->assertSame('Fechado ainda offline', $rec->descricao_encerramento);
        $this->assertSame(12180.0, (float) $rec->km_atual);

        // As duas fotos, cada uma na sua coluna
        $pasta = 'empresas/' . $c['company']->id . '/uploads/aplicativo/diario_bordo/';
        $this->assertNotNull($rec->arquivo_app);
        $this->assertNotNull($rec->arquivo_fechamento_app, 'foto do fechamento deve ser persistida');
        $this->assertNotSame($rec->arquivo_app, $rec->arquivo_fechamento_app);
        $this->assertStringContainsString('/evidencias-frota/diario_bordo/', (string) $rec->arquivo_fechamento_servidor);
        Storage::disk('local')->assertExists($pasta . $rec->arquivo_app);
        Storage::disk('local')->assertExists($pasta . $rec->arquivo_fechamento_app);
    }

    public function test_create_ja_fechado_nao_esbarra_em_ciclo_aberto_de_outro_veiculo(): void
    {
        // Um diário que nasce FECHADO não abre ciclo; não pode ser barrado pela
        // regra "1 ciclo aberto por motorista" (o ciclo aberto em outro veículo
        // continua sendo o único).
        $c = $this->cenarioBase();
        $veiculoB = $this->criarVeiculo($c['company'], 'VT-02');
        VeiculoDiarioBordo::forceCreate([
            'company_id'    => $c['company']->id,
            'id_veiculo'    => $veiculoB->id,
            'id_user'       => $c['user']->id,
            'ciclo_status'  => 'ABERTO',
            'data_cadastro' => now()->subDay(),
            'descricao_atividade' => 'Ciclo aberto no outro veículo',
        ]);

        $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'veiculo_id'          => $c['veiculo']->id,
                'data'                => now()->subHours(2)->toIso8601String(),
                'descricao_atividade' => 'Turno curto, aberto e fechado offline',
                'ciclo_status'        => 'FECHADO',
                'horario_final'       => now()->toIso8601String(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.ciclo_status', 'FECHADO');

        // Já um create ABERTO nesse cenário continua barrado
        $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'veiculo_id'          => $c['veiculo']->id,
                'data'                => now()->toIso8601String(),
                'descricao_atividade' => 'Tentativa de segundo ciclo',
                'ciclo_status'        => 'ABERTO',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.ciclo_aberto.id_veiculo', $veiculoB->id);
    }

    public function test_create_com_horario_final_sem_ciclo_status_nasce_fechado(): void
    {
        // Mesmo critério implícito do update: horário final informado = encerrado.
        $c = $this->cenarioBase();

        $this->comContexto($c['user'], $c['company'])
            ->postJson('/api/mobile/diario-bordo', [
                'veiculo_id'          => $c['veiculo']->id,
                'data'                => now()->subHours(3)->toIso8601String(),
                'descricao_atividade' => 'Cliente antigo sem ciclo_status',
                'horario_final'       => now()->toIso8601String(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.ciclo_status', 'FECHADO');
    }
}
