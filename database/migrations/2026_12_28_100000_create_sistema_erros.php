<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Registro de erros e o módulo "Erros do sistema". Como os demais, nasce sem permissão para ninguém. */
return new class extends Migration {
    private const SLUG = 'sistema.erros';

    public function up(): void
    {
        if (! Schema::hasTable('sistema_erros')) {
            Schema::create('sistema_erros', function (Blueprint $t) {
                $t->id();
                $t->char('assinatura', 64)->unique();
                $t->string('origem', 20);
                $t->string('tipo', 150);
                $t->string('mensagem', 500);
                $t->string('arquivo', 250)->nullable();
                $t->string('tela', 190)->nullable();
                $t->text('pilha')->nullable();
                $t->unsignedInteger('total')->default(0);
                $t->string('situacao', 20)->default('aberto');
                $t->timestamp('primeiro_em')->nullable();
                $t->timestamp('ultimo_em')->nullable();
                $t->timestamp('resolvido_em')->nullable();
                $t->unsignedBigInteger('resolvido_por')->nullable();
                $t->timestamp('reaberto_em')->nullable();
                $t->index(['situacao', 'ultimo_em']);
            });
        }

        if (! Schema::hasTable('sistema_erro_ocorrencias')) {
            Schema::create('sistema_erro_ocorrencias', function (Blueprint $t) {
                $t->id();
                $t->foreignId('erro_id')->constrained('sistema_erros')->cascadeOnDelete();
                // Sem chave estrangeira: o registro de erro não pode impedir nem falhar por outro cadastro.
                $t->unsignedBigInteger('company_id')->nullable()->index();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->uuid('client_uuid')->nullable()->unique();
                $t->string('tela', 190)->nullable();
                $t->string('metodo', 10)->nullable();
                $t->string('aparelho', 80)->nullable();
                $t->string('versao', 60)->nullable();
                $t->boolean('sem_rede')->default(false);
                $t->timestamp('ocorrido_em')->nullable()->index();
            });
        }

        if (! DB::table('modules')->where('slug', self::SLUG)->exists()) {
            $pai = DB::table('modules')->where('slug', 'system-config')->value('id');
            DB::table('modules')->insert([
                'slug'                     => self::SLUG,
                'name'                     => 'Erros do sistema',
                'route_name'               => 'admin.erros.index',
                'icon'                     => 'fa-solid fa-bug',
                'parent_id'                => $pai,
                'id_modulo_relacionamento' => $pai,
                'url'                      => null,
                'ordem'                    => 96,
                'sort_order'               => 96,
                'is_active'                => 1,
                'show_in_menu'             => 1,
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        }
    }

    public function down(): void
    {
        $id = DB::table('modules')->where('slug', self::SLUG)->value('id');
        if ($id) {
            DB::table('module_permissions')->where('module_id', $id)->delete();
            DB::table('modules')->where('id', $id)->delete();
        }
        Schema::dropIfExists('sistema_erro_ocorrencias');
        Schema::dropIfExists('sistema_erros');
    }
};
