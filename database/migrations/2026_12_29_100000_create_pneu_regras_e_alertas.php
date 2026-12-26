<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Regras de pneus por empresa e por medida, alertas persistidos e histórico dos e-mails. Só cria tabelas. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('pneu_politicas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $t->decimal('sulco_minimo', 4, 1);
            $t->decimal('sulco_alerta', 4, 1);
            $t->unsignedSmallInteger('inspecao_dias');
            $t->unsignedTinyInteger('dot_anos');
            $t->unsignedTinyInteger('dot_aviso_meses');
            $t->unsignedTinyInteger('vidas_max')->nullable();   // null = sem limite
            $t->json('emails')->nullable();                     // vazio = administradores da empresa
            $t->string('user_edit', 191)->nullable();
            $t->timestamps();
        });

        Schema::create('pneu_regras_medida', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('medida', 40);
            $t->string('medida_chave', 40);                     // sem espaço nem variação de escrita
            $t->unsignedSmallInteger('estoque_minimo')->nullable();
            $t->unsignedTinyInteger('vidas_max')->nullable();   // null = usa o limite da empresa
            $t->unsignedSmallInteger('pressao_min')->nullable();
            $t->unsignedSmallInteger('pressao_max')->nullable();
            $t->unsignedSmallInteger('pressao_dianteiro_min')->nullable();
            $t->unsignedSmallInteger('pressao_dianteiro_max')->nullable();
            $t->string('user_edit', 191)->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'medida_chave'], 'pneu_regras_medida_unique');
        });

        Schema::create('pneu_alertas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('tipo', 30);
            $t->string('severidade', 15);
            // Preenchida só enquanto o alerta está aberto: o banco impede dois abertos iguais.
            $t->string('chave_aberta', 120)->nullable()->unique();
            $t->foreignId('pneu_id')->nullable()->constrained('pneus')->cascadeOnDelete();
            $t->foreignId('veiculo_id')->nullable()->constrained('veiculos')->nullOnDelete();
            $t->string('posicao', 12)->nullable();
            $t->string('medida', 40)->nullable();
            $t->string('mensagem', 255);
            $t->timestamp('aberto_em')->nullable();
            $t->timestamp('agravado_em')->nullable();
            $t->timestamp('avisado_em')->nullable();
            $t->timestamp('reconhecido_em')->nullable();
            $t->foreignId('reconhecido_por')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reconhecido_obs', 255)->nullable();
            $t->timestamp('resolvido_em')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'resolvido_em', 'severidade'], 'pneu_alertas_abertos_index');
            $t->index(['pneu_id', 'resolvido_em'], 'pneu_alertas_pneu_index');
        });

        Schema::create('pneu_alerta_envios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('motivo', 15);                           // novos | resumo | teste
            $t->string('situacao', 15);                         // enviando | enviado | falhou | substituido | cancelado
            $t->json('destinatarios');
            $t->json('alertas');
            $t->unsignedTinyInteger('tentativas')->default(0);
            $t->string('erro', 255)->nullable();
            $t->timestamp('ultima_tentativa_em')->nullable();
            $t->timestamp('enviado_em')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'created_at'], 'pneu_envios_empresa_index');
            $t->index(['situacao', 'created_at'], 'pneu_envios_situacao_index');
        });
    }

    public function down(): void
    {
        foreach (['pneu_alerta_envios', 'pneu_alertas', 'pneu_regras_medida', 'pneu_politicas'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
