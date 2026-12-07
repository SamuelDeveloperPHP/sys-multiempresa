<?php

namespace App\Console\Commands;

use App\Models\Frota\Romaneio;
use App\Services\Frota\RomaneioWorkflow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AlertarRomaneios extends Command
{
    protected $signature = 'romaneios:alertar-pendencias';
    protected $description = 'Registra alertas de SLA no painel e histórico, sem duplicar avisos da mesma versão';
    public function handle(RomaneioWorkflow $flow): int
    {
        $count = 0;
        foreach (['em_aprovacao' => max(1, config('romaneios.approval_sla_hours')), 'aprovado' => max(1, config('romaneios.receipt_sla_hours')), 'disponibilizado' => max(1, config('romaneios.receipt_sla_hours'))] as $status => $hours) {
            Romaneio::withoutGlobalScopes()->where('status', $status)->where('updated_at', '<=', now()->subHours($hours))->orderBy('id')->chunkById(100, function ($rows) use ($flow, &$count, $status, $hours) {
                foreach ($rows as $row) DB::transaction(function () use ($row, $flow, &$count, $status, $hours) {
                    $root = Romaneio::withoutGlobalScopes()->lockForUpdate()->findOrFail($row->id);
                    $type = $status === 'em_aprovacao' ? 'sla_aprovacao' : 'sla_recebimento';
                    if ($root->status !== $status || $root->updated_at->gt(now()->subHours($hours)) || DB::table('romaneio_eventos')->where('romaneio_id', $root->id)->where('version', $root->current_version)->where('tipo', $type)->exists()) return;
                    $flow->event($root, $type, null, "Prazo de {$hours} hora(s) excedido; acompanhamento pela gestão."); $count++;
                }, 3);
            });
        }
        $this->line("{$count} alerta(s) registrado(s)."); return self::SUCCESS;
    }
}
