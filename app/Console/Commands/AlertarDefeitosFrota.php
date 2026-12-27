<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Frota\DefeitoEnvio;
use App\Services\Frota\Defeitos\AvisosPrazo;
use Illuminate\Console\Command;

/** Avisa por e-mail sobre defeitos críticos e prazos, uma empresa por vez. */
class AlertarDefeitosFrota extends Command
{
    protected $signature = 'frota:alertar-defeitos
                            {--empresa= : Só esta empresa (id)}
                            {--resumo : Lembra tudo o que segue fora do prazo (automático às segundas)}
                            {--dry-run : Mostra o que seria avisado, sem gravar nem enviar}
                            {--teste : Envia um e-mail de teste; exige --empresa}
                            {--email= : No teste, envia só para este endereço}';

    protected $description = 'Avisa sobre defeitos 3D críticos, perto do prazo e fora do prazo';

    public function handle(AvisosPrazo $avisos): int
    {
        $id = $this->option('empresa');
        $empresas = Company::query()->where('is_active', true)->when($id, fn ($q) => $q->whereKey($id))->orderBy('id')->get();
        if ($id && $empresas->isEmpty()) {
            $this->error('Empresa não encontrada ou inativa.');

            return self::FAILURE;
        }
        if ($this->option('teste')) {
            if (! $id) {
                $this->error('Informe a empresa: --teste --empresa=ID');

                return self::FAILURE;
            }

            return $this->mostrar($empresas->first(), $avisos->testar($empresas->first(), $this->option('email'))) ? self::SUCCESS : self::FAILURE;
        }

        $ok = true;
        foreach ($empresas as $empresa) {
            try {
                if ($this->option('dry-run')) {
                    foreach ($avisos->pendentes($empresa) as $para => $itens) {
                        $this->line("{$empresa->display_name}, ".($para ? "responsável {$itens[0]['defeito']->responsavel->name}" : 'lista da empresa').':');
                        $this->line(implode("\n", $avisos->linhas($itens)));
                    }
                    continue;
                }
                $envios = $this->option('resumo') ? array_filter([$avisos->resumir($empresa)]) : $avisos->processar($empresa);
                foreach ($envios as $envio) {
                    $ok = $this->mostrar($empresa, $envio) && $ok;
                }
            } catch (\Throwable $erro) {
                // Uma empresa com problema não pode calar as outras.
                report($erro);
                $this->error("{$empresa->display_name}: não foi possível avisar sobre os defeitos.");
                $ok = false;
            }
        }
        if ($this->option('dry-run')) {
            $this->warn('Modo --dry-run: nada foi gravado nem enviado.');
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function mostrar(Company $empresa, DefeitoEnvio $envio): bool
    {
        if ($envio->situacao === 'enviado') {
            $this->info("{$empresa->display_name}: e-mail enviado para ".count($envio->destinatarios).' destinatário(s).');

            return true;
        }
        $this->error("{$empresa->display_name}: {$envio->erro}");

        return false;
    }
}
