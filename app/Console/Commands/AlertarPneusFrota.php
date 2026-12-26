<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Frota\PneuAlertaEnvio;
use App\Services\Frota\Pneus\AvaliadorPneus;
use App\Services\Frota\Pneus\AvisosPneus;
use Illuminate\Console\Command;

/**
 * Avalia os pneus de cada empresa e envia os avisos dela, sem misturar empresas.
 *
 *   php artisan frota:alertar-pneus                        avalia e envia o que ainda não foi avisado
 *   php artisan frota:alertar-pneus --dry-run              só mostra, sem gravar nem enviar
 *   php artisan frota:alertar-pneus --reprocessar          tenta de novo os envios que falharam
 *   php artisan frota:alertar-pneus --teste --empresa=1    envia um e-mail de teste
 */
class AlertarPneusFrota extends Command
{
    protected $signature = 'frota:alertar-pneus
                            {--dry-run : Mostra o que seria avisado, sem gravar nem enviar}
                            {--empresa= : Só esta empresa (id)}
                            {--email= : Envia só para este endereço}
                            {--resumo : Inclui tudo o que está aberto e ninguém reconheceu (automático às segundas)}
                            {--reprocessar : Só tenta de novo os envios que falharam}
                            {--teste : Envia um e-mail de teste; exige --empresa}';

    protected $description = 'Avalia os pneus e avisa sobre sulco, pressão, inspeção, idade, estoque e recapagens';

    public function handle(AvaliadorPneus $avaliador, AvisosPneus $avisos): int
    {
        $empresas = Company::query()->where('is_active', true)
            ->when($this->option('empresa'), fn ($q, $id) => $q->whereKey($id))->orderBy('id')->get();

        if ($this->option('empresa') && $empresas->isEmpty()) {
            $this->error('Empresa não encontrada ou inativa.');

            return self::FAILURE;
        }
        if ($this->option('teste')) {
            if (! $this->option('empresa')) {
                $this->error('Informe a empresa: --teste --empresa=ID');

                return self::FAILURE;
            }

            return $this->mostrar($empresas->first(), $avisos->testar($empresas->first(), $this->option('email'))) ? self::SUCCESS : self::FAILURE;
        }
        if ($this->option('reprocessar')) {
            return $this->reprocessar($avisos, $empresas->modelKeys());
        }

        $resumo = $this->option('resumo') || now('America/Sao_Paulo')->isMonday();
        $ok = true;
        foreach ($empresas as $empresa) {
            try {
                if ($this->option('dry-run')) {
                    $this->simular($empresa, $avaliador);
                    continue;
                }
                $r = $avaliador->avaliar($empresa->id);
                $this->line("{$empresa->display_name}: {$r['abertos']} alerta(s) novo(s), {$r['resolvidos']} resolvido(s).");
                $envio = $avisos->enviar($empresa, $resumo, $this->option('email'));
                $ok = (! $envio || $this->mostrar($empresa, $envio)) && $ok;
            } catch (\Throwable $erro) {
                // Uma empresa com problema não pode calar as outras.
                report($erro);
                $this->error("{$empresa->display_name}: não foi possível avaliar os pneus.");
                $ok = false;
            }
        }
        if ($this->option('dry-run')) {
            $this->warn('Modo --dry-run: nada foi gravado nem enviado.');
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function simular(Company $empresa, AvaliadorPneus $avaliador): void
    {
        $achados = $avaliador->condicoes($empresa->id);
        $this->line("Empresa: {$empresa->display_name} ({$achados->count()})");
        $numeros = \App\Models\Frota\Pneu::withoutGlobalScopes()->whereKey($achados->pluck('pneu_id')->filter()->unique())->pluck('numero_fogo', 'id');
        foreach ($achados as $a) {
            $this->line("  [{$a['severidade']}] ".($a['pneu_id'] ? 'Pneu '.$numeros[$a['pneu_id']] : 'Estoque').": {$a['mensagem']}");
        }
    }

    private function reprocessar(AvisosPneus $avisos, array $empresas): int
    {
        $ok = true;
        PneuAlertaEnvio::withoutGlobalScopes()->whereIn('company_id', $empresas)->where('situacao', 'falhou')->where('motivo', '!=', 'teste')
            ->where('tentativas', '<', (int) config('frota_pneus.avisos.tentativas'))
            ->where('created_at', '>=', now()->subHours((int) config('frota_pneus.avisos.reprocessar_horas')))
            ->orderBy('id')->get()
            ->each(function (PneuAlertaEnvio $envio) use ($avisos, &$ok) {
                $r = $avisos->reenviar($envio);
                $ok = $r?->situacao !== 'falhou' && $ok;
            });

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function mostrar(Company $empresa, PneuAlertaEnvio $envio): bool
    {
        if ($envio->situacao === 'enviado') {
            $this->info("{$empresa->display_name}: e-mail enviado para ".count($envio->destinatarios).' destinatário(s).');

            return true;
        }
        $this->error("{$empresa->display_name}: {$envio->erro}");

        return false;
    }
}
