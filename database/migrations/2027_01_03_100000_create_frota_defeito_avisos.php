<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** E-mails de defeito crítico e de prazo: para quem vão, o que já foi avisado e cada tentativa de envio. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frota_defeito_politicas', function (Blueprint $t) {
            $t->boolean('avisar')->default(true)->after('horas_baixa');
            $t->json('emails')->nullable()->after('avisar'); // vazio = administradores e e-mail da empresa
        });

        // O que já foi avisado, a quem. "ciclo" muda quando o prazo ou o responsável muda, e o aviso volta a valer.
        Schema::create('frota_defeito_avisos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('defeito_id')->constrained('frota_defeitos')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id')->default(0); // 0 = a lista da empresa; senão, o responsável
            $t->string('tipo', 12);                        // critico|vencendo|vencido|atribuido
            $t->string('ciclo', 30);
            $t->timestamp('created_at')->nullable();
            $t->unique(['defeito_id', 'user_id', 'tipo', 'ciclo'], 'frota_defeito_avisos_unico');
        });

        Schema::create('frota_defeito_envios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id')->default(0);
            $t->string('motivo', 10);   // aviso|resumo|teste
            $t->string('situacao', 10); // enviando|enviado|falhou
            $t->json('destinatarios');
            $t->json('defeitos');
            $t->unsignedInteger('tentativas')->default(0);
            $t->text('erro')->nullable();
            $t->timestamp('ultima_tentativa_em')->nullable();
            $t->timestamp('enviado_em')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'user_id', 'situacao']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frota_defeito_envios');
        Schema::dropIfExists('frota_defeito_avisos');
        Schema::table('frota_defeito_politicas', fn (Blueprint $t) => $t->dropColumn(['avisar', 'emails']));
    }
};
