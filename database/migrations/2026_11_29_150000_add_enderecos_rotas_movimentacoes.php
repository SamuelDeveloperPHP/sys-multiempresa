<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('veiculos_locacaos', function (Blueprint $table) {
            $table->json('origem_endereco')->nullable();
            $table->json('destino_endereco')->nullable();
            $table->json('rota')->nullable();
        });
        DB::table('modules')->where('route_name', 'admin.frota.locacoes.index')->update(['name' => 'Movimentações']);
    }

    public function down(): void
    {
        Schema::table('veiculos_locacaos', fn (Blueprint $table) => $table->dropColumn(['origem_endereco', 'destino_endereco', 'rota']));
        DB::table('modules')->where('route_name', 'admin.frota.locacoes.index')->where('name', 'Movimentações')->update(['name' => 'Locações']);
    }
};
