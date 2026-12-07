<?php

namespace App\Services\Frota;

use App\Models\Frota\{Romaneio, RomaneioVersao};
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class RomaneioOutbox
{
    public function process(int $limit = 50): array
    {
        $counts = ['delivered' => 0, 'obsolete' => 0, 'failed' => 0];
        $items = DB::table('romaneio_outbox')->where('status', 'pending')->where('next_attempt_at', '<=', now())->orderBy('id')->limit($limit)->get();
        foreach ($items as $item) {
            try {
                $result = DB::transaction(function () use ($item) {
                    $root = Romaneio::withoutGlobalScopes()->lockForUpdate()->findOrFail($item->romaneio_id);
                    $outbox = DB::table('romaneio_outbox')->where('id', $item->id)->lockForUpdate()->first();
                    if ($outbox->status !== 'pending') return 'obsolete';
                    $version = RomaneioVersao::withoutGlobalScopes()->findOrFail($item->version_id);
                    $root->setRelation('movimentacao', \App\Models\Frota\VeiculoLocacao::withoutGlobalScopes()->where('company_id', $root->company_id)->whereNull('deleted_at')->find($root->movimentacao_id));
                    $driver = User::find($version->snapshot['motorista_user_id']);
                    if ($root->current_version !== $version->version || $root->status !== 'aprovado' || !$driver || !$root->movimentacao || !app(RomaneioAccess::class)->driver($driver, $root->movimentacao)
                        || $root->movimentacao->veiculo_id != $version->snapshot['veiculo']['id'] || $root->movimentacao->origem_endereco != $version->snapshot['origem_endereco'] || $root->movimentacao->destino_endereco != $version->snapshot['destino_endereco']) {
                        app(RomaneioWorkflow::class)->event($root, 'entrega_obsoleta', null, 'Versão ou movimentação alterada antes da disponibilização.');
                        DB::table('romaneio_outbox')->where('id', $item->id)->update(['status' => 'obsolete', 'updated_at' => now()]); return 'obsolete';
                    }
                    DB::table('romaneio_destinatarios')->insertOrIgnore(['company_id' => $root->company_id, 'version_id' => $version->id, 'user_id' => $driver->id, 'disponibilizado_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
                    $root->update(['status' => 'disponibilizado', 'lock_version' => $root->lock_version + 1]);
                    app(RomaneioWorkflow::class)->event($root, 'disponibilizado');
                    DB::table('romaneio_outbox')->where('id', $item->id)->update(['status' => 'delivered', 'attempts' => $outbox->attempts + 1, 'updated_at' => now()]);
                    return 'delivered';
                }, 3);
                $counts[$result]++;
            } catch (Throwable $exception) {
                $attempts = $item->attempts + 1;
                DB::table('romaneio_outbox')->where('id', $item->id)->where('status', 'pending')->update(['attempts' => $attempts, 'status' => $attempts >= 8 ? 'failed' : 'pending', 'next_attempt_at' => now()->addSeconds(min(7200, 30 * 2 ** min($attempts, 8))), 'last_error' => class_basename($exception), 'updated_at' => now()]);
                logger()->error('Falha ao disponibilizar romaneio', ['outbox_id' => $item->id, 'exception_type' => $exception::class]);
                $counts['failed']++;
            }
        }
        return $counts;
    }
}
