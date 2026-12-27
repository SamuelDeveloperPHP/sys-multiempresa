<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fotos do defeito e do conserto. O arquivo fica no disco privado, na pasta da empresa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('frota_defeito_fotos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('defeito_id')->constrained('frota_defeitos')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('ator')->nullable();
            $t->string('momento', 10)->default('defeito'); // defeito|conserto
            $t->string('arquivo', 255);
            $t->unsignedInteger('tamanho_bytes');
            $t->string('hash', 64);
            $t->uuid('client_uuid')->nullable(); // evita duplicar o envio da fila do celular
            $t->timestamp('created_at')->nullable();
            $t->unique(['company_id', 'client_uuid']);
            $t->unique(['defeito_id', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frota_defeito_fotos');
    }
};
