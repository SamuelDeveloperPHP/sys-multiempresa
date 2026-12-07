<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('combustiveis', function (Blueprint $table) {
            $table->string('perfil_emissao', 30)->nullable();
            $table->string('fonte_fatores', 500)->nullable();
            $table->string('referencia_fatores', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('combustiveis', fn (Blueprint $table) => $table->dropColumn(['perfil_emissao', 'fonte_fatores', 'referencia_fatores']));
    }
};
