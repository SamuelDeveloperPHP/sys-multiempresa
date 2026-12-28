<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicados = DB::table('pneus')
            ->select('company_id', 'numero_fogo', DB::raw('GROUP_CONCAT(id) as ids'))
            ->groupBy('company_id', 'numero_fogo')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicados->isNotEmpty()) {
            // O diagnóstico do sistema só funciona depois desta migration: a mensagem precisa bastar para corrigir.
            throw new \RuntimeException('Números de fogo repetidos na mesma empresa, contando os removidos: '
                .$duplicados->map(fn ($d) => "\"{$d->numero_fogo}\" na empresa {$d->company_id} (pneus de id {$d->ids})")->implode('; ')
                .'. Nada foi alterado. Deixe cada número em um pneu só e rode a migration de novo.');
        }

        $montagens = DB::table('pneus')
            ->where('situacao', 'montado')
            ->whereNull('deleted_at')
            ->get(['id', 'company_id'])
            ->map(function ($pneu) {
                $movimento = DB::table('pneu_movimentacoes')
                    ->where('pneu_id', $pneu->id)
                    ->whereIn('tipo', ['montagem', 'rodizio'])
                    ->whereNotNull('veiculo_id')
                    ->whereNotNull('posicao')
                    ->whereNull('deleted_at')
                    ->orderByDesc('data')
                    ->orderByDesc('id')
                    ->first(['id', 'veiculo_id', 'posicao', 'data']);

                if (! $pneu->company_id || ! $movimento) {
                    throw new \RuntimeException("Pneu montado {$pneu->id} não possui empresa ou movimentação válida.");
                }

                return [
                    'company_id' => (int) $pneu->company_id,
                    'pneu_id' => (int) $pneu->id,
                    'veiculo_id' => (int) $movimento->veiculo_id,
                    'posicao' => (string) $movimento->posicao,
                    'movimentacao_id' => (int) $movimento->id,
                    'montado_em' => $movimento->data,
                ];
            });

        $posicoesDuplicadas = $montagens
            ->groupBy(fn (array $item) => "{$item['company_id']}:{$item['veiculo_id']}:{$item['posicao']}")
            ->filter(fn ($grupo) => $grupo->count() > 1);

        if ($posicoesDuplicadas->isNotEmpty()) {
            throw new \RuntimeException('Mais de um pneu montado na mesma posição: '
                .$posicoesDuplicadas->map(fn ($g) => "veículo de id {$g[0]['veiculo_id']}, posição {$g[0]['posicao']} (pneus de id {$g->implode('pneu_id', ',')})")->implode('; ')
                .'. Nada foi alterado. Registre a desmontagem do que não está no veículo e rode a migration de novo.');
        }

        Schema::table('pneus', function (Blueprint $table) {
            $table->unique(['company_id', 'numero_fogo'], 'pneus_company_numero_fogo_unique');
        });

        Schema::create('pneu_montagens_ativas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('pneu_id')->unique()->constrained('pneus')->restrictOnDelete();
            $table->foreignId('veiculo_id')->constrained('veiculos')->restrictOnDelete();
            $table->string('posicao', 12);
            $table->foreignId('movimentacao_id')->nullable()->constrained('pneu_movimentacoes')->nullOnDelete();
            $table->date('montado_em');
            $table->timestamps();

            $table->unique(
                ['company_id', 'veiculo_id', 'posicao'],
                'pneu_montagens_company_veiculo_posicao_unique'
            );
            $table->index(['company_id', 'veiculo_id'], 'pneu_montagens_company_veiculo_index');
        });

        foreach ($montagens as $montagem) {
            DB::table('pneu_montagens_ativas')->insert($montagem + [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pneu_montagens_ativas');

        Schema::table('pneus', function (Blueprint $table) {
            $table->dropUnique('pneus_company_numero_fogo_unique');
        });
    }
};
