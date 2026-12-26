<?php

namespace App\Services\Frota\Pneus;

use App\Models\Company;
use App\Models\Frota\PneuAlerta;
use App\Models\Frota\PneuAlertaEnvio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * E-mails dos alertas de pneus. Cada envio fica registrado, com destinatários, tentativas e resultado.
 * O alerta só conta como avisado depois que o e-mail sai; o informativo aparece apenas no painel.
 */
class AvisosPneus
{
    /** Alertas que ainda não foram avisados. No resumo, todos os abertos que ninguém reconheceu. */
    public function pendentes(int $companyId, bool $resumo = false): Collection
    {
        return $this->abertos($companyId)->when(! $resumo, fn ($q) => $q->whereNull('avisado_em'))->get();
    }

    /** null quando não há o que avisar. */
    public function enviar(Company $empresa, bool $resumo = false, ?string $email = null): ?PneuAlertaEnvio
    {
        $alertas = $this->pendentes($empresa->id, $resumo);
        if ($alertas->isEmpty()) {
            return null;
        }
        // Um envio novo leva tudo o que está pendente: o que falhou antes não precisa mais sair.
        PneuAlertaEnvio::withoutGlobalScopes()->where('company_id', $empresa->id)->where('situacao', 'falhou')
            ->where('motivo', '!=', 'teste')->update(['situacao' => 'substituido']);

        return $this->entregar($this->registrar($empresa, $resumo ? 'resumo' : 'novos', $alertas->pluck('id')->all(), $email), $empresa, $alertas);
    }

    public function testar(Company $empresa, ?string $email = null): PneuAlertaEnvio
    {
        return $this->entregar($this->registrar($empresa, 'teste', [], $email), $empresa, collect());
    }

    /** Tenta de novo um envio que falhou. Devolve null se outra pessoa ou a rotina já o pegou. */
    public function reenviar(PneuAlertaEnvio $envio): ?PneuAlertaEnvio
    {
        $pegou = PneuAlertaEnvio::withoutGlobalScopes()->whereKey($envio->id)->where('situacao', 'falhou')
            ->update(['situacao' => 'enviando', 'updated_at' => now()]);
        if (! $pegou) {
            return null;
        }
        $envio->refresh();
        $empresa = Company::findOrFail($envio->company_id);
        // O que se resolveu ou foi reconhecido nesse meio tempo não volta a incomodar.
        $alertas = $envio->motivo === 'teste' ? collect() : $this->abertos($envio->company_id)->whereKey($envio->alertas)->get();
        if ($envio->motivo !== 'teste' && $alertas->isEmpty()) {
            $envio->update(['situacao' => 'cancelado', 'erro' => 'Os alertas deste envio já foram resolvidos ou reconhecidos.']);

            return $envio;
        }
        $envio->fill(['destinatarios' => $this->destinatarios($empresa), 'alertas' => $alertas->pluck('id')->all()]);

        return $this->entregar($envio, $empresa, $alertas);
    }

    /** @return list<string> */
    public function destinatarios(Company $empresa): array
    {
        $lista = RegrasPneus::daEmpresa($empresa->id)->politica->emails
            ?: $empresa->users()->whereIn('users.type', ['admin', 'super_admin'])->where('users.is_active', true)
                ->whereNotNull('users.email')->pluck('users.email')->push($empresa->email)->all();
        $lista = array_values(array_unique(array_filter($lista)));

        return $lista ?: array_values(array_unique(array_filter((array) config('frota.alertas_email', []))));
    }

    /** @return list<string> */
    public function linhas(Collection $alertas): array
    {
        $linhas = [];
        foreach (['critico' => 'CRÍTICO', 'atencao' => 'ATENÇÃO'] as $severidade => $titulo) {
            $grupo = $alertas->where('severidade', $severidade);
            if ($grupo->isEmpty()) {
                continue;
            }
            $linhas[] = "{$titulo} ({$grupo->count()})";
            foreach ($grupo as $a) {
                $onde = $a->pneu ? "Pneu {$a->pneu->numero_fogo}".($a->veiculo ? ", {$a->veiculo->prefixo} {$a->posicao}" : '') : 'Estoque';
                $linhas[] = "  • {$onde}: {$a->mensagem}";
            }
            $linhas[] = '';
        }

        return $linhas;
    }

    private function abertos(int $companyId)
    {
        return PneuAlerta::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('resolvido_em')->whereNull('reconhecido_em')
            ->where('severidade', '!=', 'informativo')
            ->with(['pneu' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'numero_fogo'), 'veiculo' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'prefixo')])
            ->orderBy('severidade', 'desc')->orderBy('tipo')->orderBy('id');
    }

    private function registrar(Company $empresa, string $motivo, array $alertas, ?string $email): PneuAlertaEnvio
    {
        return PneuAlertaEnvio::withoutGlobalScopes()->create([
            'company_id' => $empresa->id, 'motivo' => $motivo, 'situacao' => 'enviando',
            'destinatarios' => $email ? [$email] : $this->destinatarios($empresa), 'alertas' => $alertas,
        ]);
    }

    private function entregar(PneuAlertaEnvio $envio, Company $empresa, Collection $alertas): PneuAlertaEnvio
    {
        $envio->fill(['tentativas' => $envio->tentativas + 1, 'ultima_tentativa_em' => now(), 'erro' => null])->save();

        try {
            if (! $envio->destinatarios) {
                throw new \DomainException('Nenhum destinatário: informe os e-mails nas regras de pneus da empresa.');
            }
            $nome = $empresa->display_name;
            $corpo = $envio->motivo === 'teste'
                ? ["Este é um teste dos avisos de pneus da empresa {$nome}.", '', 'Se você recebeu, os alertas chegarão neste endereço.']
                : ["Empresa: {$nome}", '', ...$this->linhas($alertas), 'Para ver ou reconhecer os alertas: '.route('admin.frota.pneus.alertas.index')];
            $assunto = "[Frota - {$nome}] ".($envio->motivo === 'teste' ? 'Teste dos avisos de pneus'
                : ($envio->motivo === 'resumo' ? 'Resumo de pneus: ' : 'Pneus: ').$alertas->count().($alertas->count() === 1 ? ' alerta' : ' alertas'));
            Mail::raw(implode("\n", $corpo), fn ($m) => $m->to($envio->destinatarios)->subject($assunto));
        } catch (\Throwable $erro) {
            // A mensagem do servidor de e-mail pode trazer usuário e endereço: na tela fica só o essencial.
            $envio->update(['situacao' => 'falhou', 'erro' => $erro instanceof \DomainException
                ? $erro->getMessage() : 'O servidor de e-mail não aceitou a mensagem ('.class_basename($erro).').']);
            if (! $erro instanceof \DomainException) {
                report($erro);
            }

            return $envio;
        }

        $envio->update(['situacao' => 'enviado', 'enviado_em' => now()]);
        PneuAlerta::withoutGlobalScopes()->whereKey($alertas->pluck('id')->all())->update(['avisado_em' => now()]);

        return $envio;
    }
}
