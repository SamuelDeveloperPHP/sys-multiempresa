<?php

namespace Tests\Homologacao\support;

use App\Models\Company;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/** Dispara requisições em processos separados, liberados ao mesmo tempo, contra o MySQL descartável. */
trait Disputa
{
    protected function race(Company $company, array $requests, string $aceitos = '200|302|409'): array
    {
        $barrier = storage_path('disputa-'.Str::uuid());
        $processes = [];
        try {
            foreach ($requests as $i => [$actor, $url, $payload]) {
                $input = $barrier.'.'.$i.'.json';
                file_put_contents($input, json_encode([$company->id, $actor->id, $url, $payload, $barrier], JSON_THROW_ON_ERROR));
                $process = new Process([PHP_BINARY, __DIR__.'/requisicao.php', $input], base_path(), timeout: 120);
                $process->start(); $processes[] = $process;
            }
            $deadline = microtime(true) + 90;
            foreach ($processes as $i => $process) {
                while (!is_file($barrier.'.'.$i.'.json.ready')) {
                    if (!$process->isRunning() || microtime(true) >= $deadline) $this->fail('Barreira não alcançada: '.$process->getErrorOutput());
                    usleep(10000); clearstatcache();
                }
            }
            touch($barrier); $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertMatchesRegularExpression("/HTTP ({$aceitos})/", $process->getOutput(), $process->getErrorOutput());
                preg_match('/HTTP (\d+)/', $process->getOutput(), $match); $statuses[] = (int)$match[1];
            }
            sort($statuses); return $statuses;
        } finally {
            foreach ($processes as $i => $process) {
                $process->stop();
                foreach (['.json', '.json.ready'] as $suffix) if (is_file($barrier.'.'.$i.$suffix)) unlink($barrier.'.'.$i.$suffix);
            }
            if (is_file($barrier)) unlink($barrier);
        }
    }
}
