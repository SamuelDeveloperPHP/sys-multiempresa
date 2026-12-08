<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Defeitos 3D: o motorista toca a peça com defeito no modelo 3D do veículo.
 *
 * - frota_modelos_3d: biblioteca de arquivos GLB. company_id vazio = modelo padrão
 *   (mantido pelo Master, só leitura para as empresas); preenchido = modelo próprio da empresa.
 * - frota_modelo_3d_pecas: nome amigável de cada peça do GLB. company_id vazio = nome padrão;
 *   preenchido = nome que só aquela empresa vê.
 * - veiculos.modelo_3d_id: qual modelo 3D representa o veículo.
 * - frota_defeitos: o defeito apontado. Sempre de uma empresa (company_id obrigatório).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('frota_modelos_3d', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $t->string('nome', 120);
            $t->text('descricao')->nullable();
            $t->string('arquivo', 255);                        // caminho no disco local (privado)
            $t->unsignedBigInteger('tamanho_bytes')->nullable();
            $t->string('hash', 64)->nullable();                 // sha256: muda a URL quando o arquivo muda
            $t->boolean('ativo')->default(true);
            $t->string('user_create', 191)->nullable();
            $t->string('user_edit', 191)->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['company_id', 'ativo']);
        });

        Schema::create('frota_modelo_3d_pecas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('modelo_3d_id')->constrained('frota_modelos_3d')->cascadeOnDelete();
            $t->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $t->string('parte_nome', 191);                      // nome da malha dentro do GLB
            $t->string('rotulo', 191);                          // nome que aparece para o usuário
            $t->string('componente', 120)->nullable();          // sistema: Motor, Freios, Cabine...
            $t->string('user_create', 191)->nullable();
            $t->string('user_edit', 191)->nullable();
            $t->timestamps();
            $t->unique(['modelo_3d_id', 'company_id', 'parte_nome'], 'frota_modelo_3d_pecas_unica');
        });

        Schema::table('veiculos', function (Blueprint $t) {
            $t->foreignId('modelo_3d_id')->nullable()->after('modelo')
                ->constrained('frota_modelos_3d')->nullOnDelete();
        });

        Schema::create('frota_defeitos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->unsignedBigInteger('obra_id')->nullable();      // filial do veículo no momento do apontamento
            $t->foreignId('veiculo_id')->constrained('veiculos')->cascadeOnDelete();
            $t->foreignId('modelo_3d_id')->nullable()->constrained('frota_modelos_3d')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // quem apontou
            $t->string('parte_nome', 191)->nullable();
            $t->string('componente', 120)->nullable();
            $t->string('tipo', 80);
            $t->text('descricao');
            $t->json('ponto_modelo')->nullable();               // [x, y, z] no espaço do modelo
            $t->json('ponto_local')->nullable();                // [x, y, z] no espaço da peça
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->decimal('precisao_m', 8, 2)->nullable();
            $t->string('geo_erro', 191)->nullable();
            $t->string('status', 20)->default('aberto');        // aberto|em_andamento|resolvido|cancelado
            $t->boolean('lido')->default(false);
            $t->timestamp('registrado_em')->nullable();         // hora no aparelho (pode ser offline)
            $t->foreignId('manutencao_id')->nullable()->constrained('veiculo_manutencaos')->nullOnDelete();
            $t->uuid('client_uuid')->nullable();                // evita duplicar o envio da fila offline
            $t->string('user_create', 191)->nullable();
            $t->string('user_edit', 191)->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['company_id', 'status']);
            $t->index('veiculo_id');
            $t->unique(['company_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frota_defeitos');
        Schema::table('veiculos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('modelo_3d_id');
        });
        Schema::dropIfExists('frota_modelo_3d_pecas');
        Schema::dropIfExists('frota_modelos_3d');
    }
};
