<?php

namespace App\Services\Frota\Defeitos;

use App\Models\Company;
use App\Models\Frota\Defeito;
use App\Models\Frota\DefeitoEnvio;
use App\Models\Frota\DefeitoEvento;
use App\Models\Frota\DefeitoPolitica;
use App\Models\Frota\Modelo3D;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * E-mails de defeito: o crítico que chegou, o que vence em até 24 horas, o que venceu e o que passou para um
 * responsável. Cada aviso sai uma vez por prazo e por destinatário, e só conta como dado depois que o e-mail sai.
 */
class AvisosPrazo
{
    private const FUSO = 'America/Sao_Paulo';

    private const TITULOS = [
        'critico'   => 'NÃO DÁ PARA RODAR',
        'vencido'   => 'FORA DO PRAZO',
        'vencendo'  => 'VENCEM EM ATÉ 24 HORAS',
        'atribuido' => 'AGORA SOB SUA RESPONSABILIDADE',
    ];

    public function __construct(private readonly TratamentoDefeitos $tratamento) {}

    /** @return list<DefeitoEnvio> o que foi tentado agora */
    public function processar(Company $empresa): array
    {
        if (! DefeitoPolitica::avisosDaEmpresa($empresa->id)['avisar']) {
            return [];
        }
        $feitos = [];
        // A rotina e alguém no servidor podem rodar juntos; o segundo não manda de novo.
        Cache::lock("frota:avisos-defeitos:{$empresa->id}", 300)->get(function () use ($empresa, &$feitos) {
            foreach ($this->pendentes($empresa) as $userId => $itens) {
                $feitos[] = $this->entregarPendentes($empresa, $userId, $itens);
            }
        });

        return array_values(array_filter($feitos));
    }

    /**
     * O que falta avisar, por destinatário: 0 é a lista da empresa; os outros são os responsáveis.
     *
     * @return array<int, Collection<int, array{defeito: Defeito, tipo: string, marcas: array<string, string>}>>
     */
    public function pendentes(Company $empresa): array
    {
        $abertos = $this->abertos($empresa->id);
        $dados = DB::table('frota_defeito_avisos')->where('company_id', $empresa->id)->whereIn('defeito_id', $abertos->modelKeys())
            ->get(['defeito_id', 'user_id', 'tipo', 'ciclo'])->map(fn ($a) => "{$a->defeito_id}|{$a->user_id}|{$a->tipo}|{$a->ciclo}")->flip();
        $lista = array_map('mb_strtolower', $this->destinatarios($empresa));
        $podem = $this->tratamento->responsaveis($empresa->id)->pluck('id')->flip();
        $trocas = DefeitoEvento::withoutGlobalScopes()->whereIn('id', DefeitoEvento::withoutGlobalScopes()->where('company_id', $empresa->id)->where('tipo', 'responsavel')
            ->whereIn('defeito_id', $abertos->whereNotNull('responsavel_id')->modelKeys())->groupBy('defeito_id')->selectRaw('MAX(id)'))->get()->keyBy('defeito_id');

        $saida = [];
        foreach ($abertos->filter($this->podeAvisarAgora(...)) as $d) {
            $tipo = $this->tipoDePrazo($d);
            $ciclo = (string) $d->prazo_em?->getTimestamp();
            if ($tipo && ! $dados->has("{$d->id}|0|{$tipo}|{$ciclo}")) {
                $saida[0][] = ['defeito' => $d, 'tipo' => $tipo, 'marcas' => [$tipo => $ciclo]];
            }

            $r = $d->responsavel;
            if (! $r || ! $podem->has($r->id) || ! $r->email) {
                continue;
            }
            $marcas = [];
            // Quem já está na lista da empresa não recebe o mesmo aviso duas vezes. O crítico novo chega a ele como "atribuído".
            if ($tipo && $tipo !== 'critico' && ! in_array(mb_strtolower($r->email), $lista, true)) {
                $marcas[$tipo] = $ciclo;
            }
            $troca = $trocas->get($d->id);
            if ($troca && $troca->user_id !== $r->id) { // quem assumiu sozinho já sabe
                $marcas['atribuido'] = "e{$troca->id}";
            }
            $marcas = array_filter($marcas, fn ($c, $t) => ! $dados->has("{$d->id}|{$r->id}|{$t}|{$c}"), ARRAY_FILTER_USE_BOTH);
            if ($marcas) {
                $saida[$r->id][] = ['defeito' => $d, 'tipo' => array_key_first($marcas), 'marcas' => $marcas];
            }
        }

        return array_map('collect', $saida);
    }

    /** Lembrete do que segue atrasado, avisado ou não. null quando não há nada atrasado. */
    public function resumir(Company $empresa): ?DefeitoEnvio
    {
        $itens = $this->abertos($empresa->id, soVencidos: true)->map(fn (Defeito $d) => ['defeito' => $d, 'tipo' => 'vencido', 'marcas' => []]);
        if ($itens->isEmpty() || ! DefeitoPolitica::avisosDaEmpresa($empresa->id)['avisar']) {
            return null;
        }

        return $this->entregar($this->novoEnvio($empresa, 0, 'resumo'), $empresa, $itens);
    }

    public function testar(Company $empresa, ?string $email = null): DefeitoEnvio
    {
        return $this->entregar($this->novoEnvio($empresa, 0, 'teste'), $empresa, collect(), $email ? [$email] : null);
    }

    /** @return list<string> */
    public function destinatarios(Company $empresa): array
    {
        $lista = DefeitoPolitica::avisosDaEmpresa($empresa->id)['emails']
            ?: $empresa->users()->whereIn('users.type', ['admin', 'super_admin'])->where('users.is_active', true)
                ->whereNotNull('users.email')->pluck('users.email')->push($empresa->email)->all();
        $lista = array_values(array_unique(array_filter($lista)));

        return $lista ?: array_values(array_unique(array_filter((array) config('frota.alertas_email', []))));
    }

    /** @return list<string> */
    public function linhas(Collection $itens): array
    {
        $nomes = Modelo3D::withoutGlobalScopes()->whereKey($itens->pluck('defeito.modelo_3d_id')->filter()->unique())->get()->mapWithKeys(fn (Modelo3D $m) => [$m->id => $m->nomesDasPecas()]);
        $limite = (int) config('frota_defeitos.avisos.linhas');
        $linhas = [];
        foreach (self::TITULOS as $tipo => $titulo) {
            $grupo = $itens->where('tipo', $tipo);
            if ($grupo->isEmpty()) {
                continue;
            }
            $linhas[] = "{$titulo} ({$grupo->count()})";
            foreach ($grupo->take($limite) as $i) {
                $d = $i['defeito'];
                $peca = $d->parte_nome ? ' em '.($nomes[$d->modelo_3d_id][$d->parte_nome]['rotulo'] ?? str_replace('_', ' ', $d->parte_nome)) : '';
                $linhas[] = "  • {$d->veiculo->prefixo}: {$d->tipo}{$peca}, gravidade ".['critica' => 'crítica', 'alta' => 'alta', 'media' => 'média', 'baixa' => 'baixa'][$d->gravidade]
                    .($d->prazo_em ? ', prazo '.$d->prazo_em->copy()->timezone(self::FUSO)->format('d/m/Y H:i') : '')
                    .', '.($d->responsavel ? "responsável: {$d->responsavel->name}" : 'sem responsável');
                $linhas[] = '    '.route('admin.frota.defeitos-3d.index', ['abrir' => $d->id]);
            }
            if ($grupo->count() > $limite) {
                $linhas[] = '  … e mais '.($grupo->count() - $limite).'.';
            }
            $linhas[] = '';
        }

        return $linhas;
    }

    // ---------------------------------------------------------------------

    private function abertos(int $empresa, bool $soVencidos = false): \Illuminate\Database\Eloquent\Collection
    {
        return Defeito::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $empresa)->whereIn('status', [Defeito::STATUS_ABERTO, Defeito::STATUS_EM_ANDAMENTO])
            ->when($soVencidos, fn ($q) => $q->where('prazo_em', '<', now()))
            ->whereIn('veiculo_id', DB::table('veiculos')->select('id')->where('company_id', $empresa)->whereNull('deleted_at'))
            ->with(['veiculo' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'prefixo'), 'responsavel:id,name,email'])
            ->orderByRaw('CASE WHEN prazo_em IS NULL THEN 1 ELSE 0 END')->orderBy('prazo_em')->orderBy('id')->get();
    }

    /** Fora do horário só o crítico avisa; o resto sai na primeira rodada da manhã. */
    private function podeAvisarAgora(Defeito $d): bool
    {
        $hora = now(self::FUSO)->hour;

        return $d->gravidade === 'critica' || ($hora >= config('frota_defeitos.avisos.inicio') && $hora < config('frota_defeitos.avisos.fim'));
    }

    private function tipoDePrazo(Defeito $d): ?string
    {
        return match (true) {
            $d->vencido() => 'vencido',
            $d->gravidade === 'critica' && $d->status === Defeito::STATUS_ABERTO => 'critico',
            // Prazo que já nasceu com menos de um dia não precisa de véspera.
            $d->prazo_em && $d->prazo_em->lte(now()->addDay()) && $d->prazo_em->gt($d->created_at->copy()->addDay()) => 'vencendo',
            default => null,
        };
    }

    private function entregarPendentes(Company $empresa, int $userId, Collection $itens): ?DefeitoEnvio
    {
        $falho = DefeitoEnvio::withoutGlobalScopes()->where('company_id', $empresa->id)->where('user_id', $userId)
            ->where('motivo', 'aviso')->where('situacao', 'falhou')->latest('id')->first();
        // Servidor de e-mail fora do ar: espera cada vez mais, até uma hora, em vez de insistir a cada rodada.
        if ($falho && $falho->ultima_tentativa_em->copy()->addMinutes(min(60, 5 * 2 ** min(5, $falho->tentativas - 1)))->isFuture()) {
            return null;
        }
        $envio = $this->entregar($falho ?? $this->novoEnvio($empresa, $userId, 'aviso'), $empresa, $itens, $userId ? [$itens[0]['defeito']->responsavel->email] : null);
        if ($envio->situacao === 'enviado') {
            DB::table('frota_defeito_avisos')->insertOrIgnore($itens->flatMap(fn ($i) => collect($i['marcas'])->map(fn ($ciclo, $tipo) => [
                'company_id' => $empresa->id, 'defeito_id' => $i['defeito']->id, 'user_id' => $userId, 'tipo' => $tipo, 'ciclo' => $ciclo, 'created_at' => now(),
            ])->values())->all());
        }

        return $envio;
    }

    private function novoEnvio(Company $empresa, int $userId, string $motivo): DefeitoEnvio
    {
        return new DefeitoEnvio(['company_id' => $empresa->id, 'user_id' => $userId, 'motivo' => $motivo, 'tentativas' => 0]);
    }

    private function entregar(DefeitoEnvio $envio, Company $empresa, Collection $itens, ?array $para = null): DefeitoEnvio
    {
        $envio->fill(['situacao' => 'enviando', 'destinatarios' => $para ?? $this->destinatarios($empresa), 'defeitos' => $itens->pluck('defeito.id')->values()->all(),
            'tentativas' => $envio->tentativas + 1, 'ultima_tentativa_em' => now(), 'erro' => null])->save();
        try {
            if (! $envio->destinatarios) {
                throw new \DomainException('Nenhum destinatário: informe os e-mails em Defeitos 3D > Prazos e avisos.');
            }
            $nome = $empresa->display_name;
            $corpo = $envio->motivo === 'teste'
                ? ["Este é um teste dos avisos de defeitos da empresa {$nome}.", '', 'Se você recebeu, os avisos chegarão neste endereço.']
                : ["Empresa: {$nome}", '', ...$this->linhas($itens), 'Todos os defeitos: '.route('admin.frota.defeitos-3d.index')];
            $quantos = $itens->count() === 1 ? '1 defeito' : $itens->count().' defeitos';
            $assunto = "[Frota - {$nome}] ".match (true) {
                $envio->motivo === 'teste' => 'Teste dos avisos de defeitos',
                $envio->motivo === 'resumo' => "Resumo: {$quantos} fora do prazo",
                $itens->contains('tipo', 'critico') => ($c = $itens->where('tipo', 'critico'))->count() === 1 ? "{$c->first()['defeito']->veiculo->prefixo} não pode rodar" : "{$c->count()} defeitos críticos",
                $itens->contains('tipo', 'vencido') => "{$quantos} para tratar, há prazo vencido",
                default => "{$quantos} para tratar",
            };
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

        return $envio;
    }
}
