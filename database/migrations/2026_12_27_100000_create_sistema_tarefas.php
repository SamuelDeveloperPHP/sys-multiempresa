<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro das tarefas agendadas, da situação de cada verificação e o módulo "Saúde do sistema".
 * Como os demais módulos novos, nasce sem permissão para ninguém.
 */
return new class extends Migration {
    private const SLUG = 'sistema.saude';

    public function up(): void
    {
        if (! Schema::hasTable('sistema_tarefas')) {
            Schema::create('sistema_tarefas', function (Blueprint $t) {
                $t->id();
                $t->string('comando', 191)->unique();
                $t->timestamp('ultimo_inicio')->nullable();
                $t->timestamp('ultimo_sucesso')->nullable();
                $t->timestamp('ultima_falha')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('sistema_saude')) {
            Schema::create('sistema_saude', function (Blueprint $t) {
                $t->string('verificacao', 40)->primary();
                $t->string('situacao', 20);
                $t->timestamp('desde')->nullable();
                $t->timestamp('avisado_em')->nullable();
            });
        }

        if (! DB::table('modules')->where('slug', self::SLUG)->exists()) {
            $pai = DB::table('modules')->where('slug', 'system-config')->value('id');
            DB::table('modules')->insert([
                'slug'                     => self::SLUG,
                'name'                     => 'Saúde do sistema',
                'route_name'               => 'admin.saude.index',
                'icon'                     => 'fa-solid fa-heart-pulse',
                'parent_id'                => $pai,
                'id_modulo_relacionamento' => $pai,
                'url'                      => null,
                'ordem'                    => 95,
                'sort_order'               => 95,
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
        Schema::dropIfExists('sistema_saude');
        Schema::dropIfExists('sistema_tarefas');
    }
};
