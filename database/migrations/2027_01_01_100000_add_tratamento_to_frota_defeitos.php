<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tratamento do defeito: gravidade, prazo, responsável, solução, histórico e todas as manutenções que ele já teve. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frota_defeitos', function (Blueprint $t) {
            $t->string('gravidade', 10)->default('media')->after('descricao'); // baixa|media|alta|critica
            $t->timestamp('prazo_em')->nullable()->after('status');           // vazio = registrado antes de existir prazo
            $t->boolean('prazo_manual')->default(false)->after('prazo_em');
            $t->foreignId('responsavel_id')->nullable()->after('prazo_manual')->constrained('users')->nullOnDelete();
            $t->text('solucao')->nullable()->after('responsavel_id');         // o que foi feito, ou por que foi cancelado
            $t->timestamp('encerrado_em')->nullable()->after('solucao');
            $t->foreignId('encerrado_por')->nullable()->after('encerrado_em')->constrained('users')->nullOnDelete();
            $t->index(['company_id', 'status', 'prazo_em'], 'frota_defeitos_prazo_index');
        });

        Schema::create('frota_defeito_eventos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('defeito_id')->constrained('frota_defeitos')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('ator')->nullable(); // continua legível se o usuário for removido
            $t->string('tipo', 20);         // situacao|gravidade|prazo|responsavel|manutencao|comentario
            $t->string('de', 191)->nullable();
            $t->string('para', 191)->nullable();
            $t->text('texto')->nullable();
            $t->foreignId('manutencao_id')->nullable()->constrained('veiculo_manutencaos')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });

        // frota_defeitos.manutencao_id é a manutenção atual; aqui ficam todas, inclusive as de antes de uma reabertura.
        Schema::create('frota_defeito_manutencao', function (Blueprint $t) {
            $t->foreignId('defeito_id')->constrained('frota_defeitos')->cascadeOnDelete();
            $t->foreignId('manutencao_id')->constrained('veiculo_manutencaos')->cascadeOnDelete();
            $t->primary(['defeito_id', 'manutencao_id']);
        });

        Schema::create('frota_defeito_politicas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            foreach (['critica', 'alta', 'media', 'baixa'] as $gravidade) {
                $t->unsignedSmallInteger("horas_{$gravidade}");
            }
            $t->string('user_edit', 191)->nullable();
            $t->timestamps();
        });

        DB::statement('INSERT INTO frota_defeito_manutencao (defeito_id, manutencao_id) SELECT id, manutencao_id FROM frota_defeitos WHERE manutencao_id IS NOT NULL');
        // Antes, cancelar ou remover a manutenção deixava o defeito preso a ela.
        DB::table('frota_defeitos')->whereIn('status', ['aberto', 'em_andamento'])
            ->whereIn('manutencao_id', DB::table('veiculo_manutencaos')->select('id')->where(fn ($q) => $q->whereNotNull('deleted_at')->orWhere('situacao', 4)))
            ->update(['manutencao_id' => null, 'status' => 'aberto']);
    }

    public function down(): void
    {
        Schema::dropIfExists('frota_defeito_politicas');
        Schema::dropIfExists('frota_defeito_manutencao');
        Schema::dropIfExists('frota_defeito_eventos');
        Schema::table('frota_defeitos', function (Blueprint $t) {
            $t->dropIndex('frota_defeitos_prazo_index');
            $t->dropConstrainedForeignId('responsavel_id');
            $t->dropConstrainedForeignId('encerrado_por');
            $t->dropColumn(['gravidade', 'prazo_em', 'prazo_manual', 'solucao', 'encerrado_em']);
        });
    }
};
