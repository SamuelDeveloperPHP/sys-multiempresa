<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quem fez o quê em cada pneu. A chave impede que o reenvio da mesma solicitação registre tudo de novo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pneu_operacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->uuid('chave')->nullable();
            $table->string('tipo', 30);
            $table->string('origem', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ator')->nullable(); // continua legível se o usuário for removido
            $table->foreignId('veiculo_id')->nullable()->constrained('veiculos')->nullOnDelete();
            $table->text('motivo')->nullable();
            $table->json('dados')->nullable();
            $table->json('resultado')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'chave'], 'pneu_operacoes_empresa_chave_unique');
            $table->index(['company_id', 'created_at'], 'pneu_operacoes_empresa_data_index');
        });

        Schema::create('pneu_operacao_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operacao_id')->constrained('pneu_operacoes')->cascadeOnDelete();
            $table->foreignId('pneu_id')->constrained('pneus')->cascadeOnDelete();
            $table->json('antes')->nullable();
            $table->json('depois')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pneu_operacao_itens');
        Schema::dropIfExists('pneu_operacoes');
    }
};
