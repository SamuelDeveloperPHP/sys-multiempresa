<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pneus', fn (Blueprint $table) => $table->foreignId('obra_id')->nullable()->constrained('obras')->restrictOnDelete());
        DB::table('pneus')->whereNull('obra_id')->update(['obra_id' => DB::raw('(SELECT v.obra_id FROM pneu_montagens_ativas AS ma JOIN veiculos AS v ON v.id = ma.veiculo_id WHERE ma.pneu_id = pneus.id AND ma.company_id = pneus.company_id AND v.company_id = pneus.company_id LIMIT 1)')]);
    }
    public function down(): void { Schema::table('pneus', fn (Blueprint $table) => $table->dropConstrainedForeignId('obra_id')); }
};
