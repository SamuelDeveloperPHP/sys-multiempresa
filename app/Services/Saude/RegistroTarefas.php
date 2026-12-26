<?php

namespace App\Services\Saude;

use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as Tarefa;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Anota quando cada tarefa agendada rodou e se deu certo.
 * Uma falha ao anotar nunca impede a tarefa de rodar.
 */
class RegistroTarefas
{
    public function iniciou(ScheduledTaskStarting $evento): void
    {
        try {
            $r = DB::table('sistema_tarefas')->where('comando', mb_substr(self::nome($evento->task), 0, 191))->first();
            // A execução anterior ainda não terminou: guarda o início dela, para notar que travou.
            if ($r?->ultimo_inicio && $r->ultimo_inicio > max($r->ultimo_sucesso, $r->ultima_falha)) {
                return;
            }
        } catch (\Throwable) {
            // anotar() registra o problema.
        }
        $this->anotar($evento->task, 'ultimo_inicio');
    }

    public function terminou(ScheduledTaskFinished $evento): void
    {
        // Em segundo plano, aqui a tarefa só foi disparada; o fim chega em outro evento.
        if (! $evento->task->runInBackground) {
            $this->concluir($evento->task);
        }
    }

    public function terminouEmSegundoPlano(ScheduledBackgroundTaskFinished $evento): void
    {
        $this->concluir($evento->task);
    }

    public function falhou(ScheduledTaskFailed $evento): void
    {
        $this->anotar($evento->task, 'ultima_falha');
    }

    /** "romaneios:processar-outbox", sem o caminho do PHP. */
    public static function nome(Tarefa $tarefa): string
    {
        return preg_match('/artisan[\'"]?\s+(.+)$/', (string) $tarefa->command, $m)
            ? trim($m[1])
            : $tarefa->getSummaryForDisplay();
    }

    /** Cadastra as tarefas do agendamento, para notar também a que nunca rodou. */
    public function conhecer(Schedule $agenda): void
    {
        $agora = now();
        DB::table('sistema_tarefas')->insertOrIgnore(array_map(
            fn ($tarefa) => ['comando' => mb_substr(self::nome($tarefa), 0, 191), 'created_at' => $agora, 'updated_at' => $agora],
            $agenda->events()
        ));
    }

    private function concluir(Tarefa $tarefa): void
    {
        // Sem código de saída: foi pulada porque a execução anterior ainda não terminou.
        if ($tarefa->exitCode === null) {
            return;
        }
        $this->anotar($tarefa, $tarefa->exitCode === 0 ? 'ultimo_sucesso' : 'ultima_falha');
    }

    private function anotar(Tarefa $tarefa, string $coluna): void
    {
        try {
            $agora = now();
            DB::table('sistema_tarefas')->upsert(
                [['comando' => mb_substr(self::nome($tarefa), 0, 191), $coluna => $agora, 'created_at' => $agora, 'updated_at' => $agora]],
                ['comando'],
                [$coluna, 'updated_at']
            );
        } catch (\Throwable $e) {
            Log::warning('Saúde: não foi possível anotar a tarefa agendada.', ['erro' => class_basename($e)]);
        }
    }
}
