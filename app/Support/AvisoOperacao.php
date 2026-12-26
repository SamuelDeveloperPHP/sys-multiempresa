<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Aviso de operação do servidor, por e-mail e no log. Uma falha de e-mail nunca esconde o problema original. */
class AvisoOperacao
{
    /** @param list<string> $linhas */
    public function enviar(string $area, string $titulo, array $linhas, string $orientacao, string $nivel = 'critical'): bool
    {
        Log::log($nivel, "{$area}: {$titulo}", ['detalhes' => $linhas]);

        try {
            $destinatarios = $this->destinatarios();
            if (! $destinatarios) {
                Log::error("{$area}: nenhum destinatário para o aviso (BACKUP_AVISOS_EMAIL).");

                return false;
            }
            $corpo = implode("\n", [
                $titulo.' em '.config('app.url').'.', '',
                ...array_map(fn ($linha) => '- '.$linha, $linhas), '',
                $orientacao,
            ]);
            Mail::raw($corpo, fn ($mensagem) => $mensagem->to($destinatarios)->subject('['.config('app.name').'] '.$titulo));

            return true;
        } catch (\Throwable $e) {
            Log::error("{$area}: o aviso por e-mail não saiu.", ['erro' => class_basename($e)]);

            return false;
        }
    }

    /** @return list<string> */
    private function destinatarios(): array
    {
        return array_values(array_filter(
            config('backup.avisos_email')
                ?: config('frota.alertas_email')
                ?: User::query()->where('type', 'super_admin')->where('is_active', true)->pluck('email')->all()
        ));
    }
}
