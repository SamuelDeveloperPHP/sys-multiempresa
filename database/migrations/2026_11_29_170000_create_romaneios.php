<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('romaneios', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('movimentacao_id')->constrained('veiculos_locacaos')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('numero', 40); $t->string('status', 30)->default('rascunho');
            $t->unsignedInteger('current_version')->default(0); $t->unsignedInteger('lock_version')->default(1);
            $t->json('rascunho'); $t->timestamps(); $t->unique(['company_id', 'numero']); $t->index(['company_id', 'status', 'updated_at']);
        });
        Schema::create('romaneio_versoes', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('romaneio_id')->constrained('romaneios')->restrictOnDelete();
            $t->unsignedInteger('version'); $t->json('snapshot'); $t->char('hash', 64);
            $t->foreignId('submitted_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->unique(['romaneio_id', 'version']);
        });
        Schema::create('romaneio_aprovacoes', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('version_id')->constrained('romaneio_versoes')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('decision', 20); $t->text('motivo')->nullable(); $t->timestamps(); $t->unique('version_id');
        });
        Schema::create('romaneio_destinatarios', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('version_id')->constrained('romaneio_versoes')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('disponibilizado_em'); $t->timestamp('visualizado_em')->nullable(); $t->timestamps();
            $t->unique(['version_id', 'user_id']); $t->index(['company_id', 'user_id']);
        });
        Schema::create('romaneio_recebimentos', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('version_id')->constrained('romaneio_versoes')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete(); $t->uuid('client_uuid');
            $t->char('hash', 64); $t->timestamp('recebido_em'); $t->string('ip', 45)->nullable(); $t->timestamps();
            $t->unique(['version_id', 'user_id']); $t->unique(['company_id', 'client_uuid']);
        });
        Schema::create('romaneio_eventos', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('romaneio_id')->constrained('romaneios')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('version'); $t->string('tipo', 40); $t->text('motivo')->nullable(); $t->json('dados')->nullable(); $t->timestamps();
            $t->uuid('client_uuid')->nullable(); $t->unique(['company_id', 'client_uuid']);
        });
        Schema::create('romaneio_outbox', function (Blueprint $t) {
            $t->id(); $t->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $t->foreignId('romaneio_id')->constrained('romaneios')->restrictOnDelete();
            $t->foreignId('version_id')->constrained('romaneio_versoes')->restrictOnDelete();
            $t->string('status', 20)->default('pending'); $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('next_attempt_at')->nullable(); $t->string('last_error', 120)->nullable(); $t->timestamps();
            $t->unique('version_id'); $t->index(['status', 'next_attempt_at']);
        });
        $parent = DB::table('modules')->where('slug', 'frota')->value('id');
        foreach (['romaneios' => 'Romaneios de carga', 'romaneios-aprovacoes' => 'Aprovação de romaneios', 'romaneios-recebimentos' => 'Romaneios do motorista (PWA)'] as $slug => $name) {
            DB::table('modules')->updateOrInsert(['slug' => 'frota.'.$slug], ['name' => $name, 'route_name' => 'admin.frota.'.$slug.'.index', 'url' => 'admin.frota.'.$slug.'.index', 'parent_id' => $parent, 'is_active' => true, 'show_in_menu' => true, 'sort_order' => 50, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('modules')->where('slug', 'frota.romaneios-recebimentos')->update(['route_name' => 'mobile.romaneios.index', 'url' => 'mobile.romaneios.index', 'show_in_menu' => false]);
        // Sem concessão automática: configurar solicitantes, aprovadores e motoristas nos níveis de acesso.
    }

    public function down(): void
    {
        foreach (['romaneio_outbox', 'romaneio_eventos', 'romaneio_recebimentos', 'romaneio_destinatarios', 'romaneio_aprovacoes', 'romaneio_versoes', 'romaneios'] as $table) Schema::dropIfExists($table);
        // Preservar módulos/permissões que possam ter sido configurados pelo administrador.
    }
};
