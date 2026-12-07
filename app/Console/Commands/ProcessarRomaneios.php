<?php

namespace App\Console\Commands;

use App\Services\Frota\RomaneioOutbox;
use Illuminate\Console\Command;

class ProcessarRomaneios extends Command
{
    protected $signature = 'romaneios:processar-outbox {--retry-failed : Recolocar falhas permanentes na fila}';
    protected $description = 'Disponibiliza romaneios aprovados com retry e deduplicação';
    public function handle(RomaneioOutbox $outbox): int
    {
        if ($this->option('retry-failed')) \Illuminate\Support\Facades\DB::table('romaneio_outbox')->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()]);
        $result = $outbox->process(); $this->line(json_encode($result));
        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
