<?php

namespace App\Services\Backup;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Avisa por e-mail e no log. Uma falha de e-mail nunca esconde o problema original. */
class AvisoBackup
{
    /** @param list<string> $linhas */
    public function enviar(string $titulo, array $linhas): void
    {
        Log::critical("Backup: {$titulo}", ['detalhes' => $linhas]);

        try {
            $destinatarios = $this->destinatarios();
            if (! $destinatarios) {
                Log::error('Backup: nenhum destinatário para o aviso (BACKUP_AVISOS_EMAIL).');

                return;
            }
            $corpo = implode("\n", [
                $titulo.' em '.config('app.url').'.', '',
                ...array_map(fn ($linha) => '- '.$linha, $linhas), '',
                'No servidor, "php artisan backup:listar" mostra a situação. O que fazer está em docs/backup-restauracao.md.',
            ]);
            Mail::raw($corpo, fn ($mensagem) => $mensagem->to($destinatarios)->subject('['.config('app.name').'] '.$titulo));
        } catch (\Throwable $e) {
            Log::error('Backup: o aviso por e-mail não saiu.', ['erro' => class_basename($e)]);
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
