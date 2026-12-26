<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modelos 3D comprados: a licença exige dificultar que o usuário copie o arquivo.
 * Eles ficam cifrados no disco e no envio; `chave` guarda a chave de cada um,
 * cifrada com a APP_KEY. Vazia = modelo comum (GLB aberto).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('frota_modelos_3d', function (Blueprint $t) {
            $t->text('chave')->nullable()->after('hash');
        });
    }

    public function down(): void
    {
        // Sem a chave, o arquivo cifrado nunca mais abre.
        if (DB::table('frota_modelos_3d')->whereNotNull('chave')->whereNull('deleted_at')->exists()) {
            throw new RuntimeException('Há modelos 3D protegidos: apagar a coluna "chave" tornaria os arquivos deles ilegíveis. Exclua-os antes de desfazer esta migração.');
        }

        Schema::table('frota_modelos_3d', function (Blueprint $t) {
            $t->dropColumn('chave');
        });
    }
};
