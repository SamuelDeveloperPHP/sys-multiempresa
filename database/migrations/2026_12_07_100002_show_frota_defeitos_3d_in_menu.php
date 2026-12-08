<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * As telas do Defeitos 3D existem: os módulos passam a aparecer no menu de Frota
 * (para quem tem a permissão de listar).
 */
return new class extends Migration {
    private const SLUGS = ['frota.defeitos-3d', 'frota.modelos-3d'];

    public function up(): void
    {
        DB::table('modules')->whereIn('slug', self::SLUGS)->update(['show_in_menu' => 1, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('modules')->whereIn('slug', self::SLUGS)->update(['show_in_menu' => 0, 'updated_at' => now()]);
    }
};
