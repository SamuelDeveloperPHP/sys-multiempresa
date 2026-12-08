<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registra os módulos do Defeitos 3D dentro de Frota. Idempotente.
 * Ficam fora do menu até as telas existirem (etapa 2); as permissões
 * já podem ser dadas pela tela de usuários.
 */
return new class extends Migration {
    private const MODULOS = [
        ['slug' => 'frota.defeitos-3d', 'name' => 'Defeitos 3D', 'route_name' => 'admin.frota.defeitos-3d.index', 'icon' => 'fa-solid fa-cube', 'ordem' => 295],
        ['slug' => 'frota.modelos-3d', 'name' => 'Modelos 3D', 'route_name' => 'admin.frota.modelos-3d.index', 'icon' => 'fa-solid fa-cubes', 'ordem' => 296],
    ];

    public function up(): void
    {
        $frotaId = DB::table('modules')->where('slug', 'frota')->value('id');
        if (! $frotaId) return;

        foreach (self::MODULOS as $m) {
            if (DB::table('modules')->where('slug', $m['slug'])->exists()) continue;

            DB::table('modules')->insert([
                'slug'                     => $m['slug'],
                'name'                     => $m['name'],
                'route_name'               => $m['route_name'],
                'icon'                     => $m['icon'],
                'parent_id'                => $frotaId,
                'id_modulo_relacionamento' => $frotaId,
                'url'                      => null,
                'ordem'                    => $m['ordem'],
                'sort_order'               => $m['ordem'],
                'is_active'                => 1,
                'show_in_menu'             => 0,
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::MODULOS as $m) {
            $id = DB::table('modules')->where('slug', $m['slug'])->value('id');
            if ($id) {
                DB::table('module_permissions')->where('module_id', $id)->delete();
                DB::table('modules')->where('id', $id)->delete();
            }
        }
    }
};
