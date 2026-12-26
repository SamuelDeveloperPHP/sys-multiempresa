<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Índices das consultas de pneus. Medição antes e depois em docs/pneus-desempenho.md. */
return new class extends Migration
{
    private const INDICES = [
        'pneus'                  => [['company_id', 'deleted_at', 'situacao', 'medida'], 'pneus_empresa_situacao_index'],
        'veiculo_quilometragems' => [['veiculo_id', 'quilometragem_nova'], 'quilometragem_veiculo_maior_index'],
        'veiculo_horimetro'      => [['veiculo_id', 'horimetro_novo'], 'horimetro_veiculo_maior_index'],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $tabela => [$colunas, $nome]) {
            if (Schema::hasTable($tabela) && ! Schema::hasIndex($tabela, $nome)) {
                Schema::table($tabela, fn (Blueprint $t) => $t->index($colunas, $nome));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabela => [, $nome]) {
            if (Schema::hasTable($tabela) && Schema::hasIndex($tabela, $nome)) {
                Schema::table($tabela, fn (Blueprint $t) => $t->dropIndex($nome));
            }
        }
    }
};
