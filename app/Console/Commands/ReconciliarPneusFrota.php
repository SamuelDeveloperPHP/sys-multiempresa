<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Frota\Pneus\DiagnosticoPneus;
use DomainException;
use Illuminate\Console\Command;

class ReconciliarPneusFrota extends Command
{
    protected $signature = 'frota:reconciliar-pneus
                            {--empresa= : Id da empresa; sem ele, mostra todas}
                            {--aplicar : Aplica as correções sugeridas (exige --empresa)}
                            {--force : Aplica sem perguntar}
                            {--json : Mostra o relatório em JSON}';

    protected $description = 'Mostra dados de pneus que se contradizem e, com --aplicar, corrige os que têm resposta no histórico';

    public function handle(DiagnosticoPneus $diagnostico): int
    {
        $id = $this->option('empresa');
        if ($id !== null && ! ctype_digit((string) $id)) {
            $this->error('A opção --empresa deve ser o número da empresa.');

            return self::INVALID;
        }
        if ($this->option('aplicar') && ($id === null || $this->option('json'))) {
            $this->error('Para corrigir, use --aplicar com --empresa e sem --json.');

            return self::INVALID;
        }
        $empresas = Company::query()->when($id, fn ($q) => $q->whereKey($id))->orderBy('id')->pluck('name', 'id');
        if ($empresas->isEmpty()) {
            $this->error('Empresa não encontrada.');

            return self::INVALID;
        }
        $achados = $empresas->map(fn ($nome, $empresa) => $diagnostico->listar($empresa));
        if ($this->option('json')) {
            $this->line((string) json_encode($achados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        foreach ($achados as $empresa => $lista) {
            $this->info("{$empresas[$empresa]} (empresa {$empresa}): ".($lista->isEmpty() ? 'nenhum problema' : $lista->count().' '.($lista->count() === 1 ? 'problema' : 'problemas')));
            if ($lista->isNotEmpty()) {
                $this->table(['Problema', 'Pneu', 'Detalhe', 'Correção'], $lista->map(fn ($a) => [DiagnosticoPneus::TIPOS[$a['tipo']][0], $a['numero_fogo'], $a['detalhe'], $a['correcao'] ?? 'Conferir'])->all());
            }
        }
        if (! $this->option('aplicar')) {
            $this->line('Nada foi alterado.');

            return self::SUCCESS;
        }

        return $this->aplicar($diagnostico, (int) $id, $achados[(int) $id]->whereNotNull('correcao'));
    }

    private function aplicar(DiagnosticoPneus $diagnostico, int $empresa, $lista): int
    {
        if ($lista->isEmpty()) {
            $this->line('Não há correção para aplicar.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Aplicar {$lista->count()} ".($lista->count() === 1 ? 'correção' : 'correções').' nesta empresa?')) {
            $this->line('Nada foi alterado.');

            return self::SUCCESS;
        }
        $falhas = 0;
        foreach ($lista as $a) {
            try {
                $this->line("{$a['numero_fogo']}: ".$diagnostico->corrigir($empresa, $a['pneu_id'], $a['tipo'], 'Correção pelo comando frota:reconciliar-pneus', null));
            } catch (DomainException $e) {
                $falhas++;
                $this->warn("{$a['numero_fogo']}: {$e->getMessage()}");
            }
        }

        return $falhas ? self::FAILURE : self::SUCCESS;
    }
}
