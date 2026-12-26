<?php

namespace App\Services\Erros;

use App\Helpers\CompanyContext;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Guarda os erros agrupados: o mesmo problema é uma linha, com contagem e as últimas ocorrências.
 * Nunca lança exceção: o erro original já está sendo tratado e continua no arquivo de log.
 */
class RegistroErros
{
    public const ORIGENS = ['servidor', 'console', 'painel', 'mobile'];

    private bool $gravando = false;

    public function excecao(Throwable $e): void
    {
        $this->protegido(function () use ($e) {
            $motivo = $e instanceof QueryException && $e->getPrevious() ? $e->getPrevious()->getMessage() : $e->getMessage();
            $arquivo = $this->arquivoDoSistema($e);
            $pilha = [$e->getFile().':'.$e->getLine()];
            foreach ($e->getTrace() as $q) {
                // Só arquivo e função: os argumentos podem ter dados.
                $pilha[] = ($q['file'] ?? '[interno]').(isset($q['line']) ? ':'.$q['line'] : '').' '.($q['class'] ?? '').($q['type'] ?? '').$q['function'].'()';
            }
            $this->doServidor(class_basename($e), $motivo, $arquivo, LimpaTexto::pilha($pilha));
        });
    }

    /** Muitos controllers tratam a falha e só escrevem no log; esse evento é o que resta dela. */
    public function log(MessageLogged $evento): void
    {
        if (! in_array($evento->level, ['error', 'critical', 'alert', 'emergency'], true)
            || ($evento->context['exception'] ?? null) instanceof Throwable) {
            return; // a exceção chega por excecao()
        }
        $this->protegido(function () use ($evento) {
            // Do contexto só entra o tipo ou a linha do erro; o resto pode ter dados do registro.
            $arquivo = is_string($evento->context['file'] ?? null)
                ? Str::after(str_replace('\\', '/', $evento->context['file']), str_replace('\\', '/', base_path()).'/').':'.(int) ($evento->context['line'] ?? 0)
                : null;
            $detalhe = $evento->context['msg'] ?? $evento->context['message'] ?? $evento->context['error'] ?? $evento->context['erro'] ?? $evento->context['exception_type'] ?? null;
            $this->doServidor('Log', $evento->message.(is_string($detalhe) ? ": {$detalhe}" : ''), $arquivo, null);
        });
    }

    /** @param array{id: string, origem: string, tipo: string, mensagem: string, tela?: ?string, pilha?: ?string, ocorrido_em: string, usuario?: ?int, empresa?: ?int, sem_rede?: bool, versao?: ?string} $item */
    public function navegador(array $item, User $user, ?string $userAgent): void
    {
        $this->protegido(function () use ($item, $user, $userAgent) {
            if (DB::table('sistema_erro_ocorrencias')->where('client_uuid', $item['id'])->exists()) {
                return; // reenvio
            }
            // O aparelho pode ter trocado de motorista antes de enviar: não culpa quem está logado agora.
            $doUsuario = (int) ($item['usuario'] ?? 0) === (int) $user->id;
            $empresa = $doUsuario ? ($item['empresa'] ?? null) : null;
            if ($empresa && ! $user->companies()->whereKey($empresa)->exists()) {
                $empresa = null;
            }
            // O relógio do aparelho pode estar errado.
            $agora = Carbon::now();
            $quando = Carbon::parse($item['ocorrido_em'])->utc();
            $quando = $quando->gt($agora) || $quando->lt($agora->copy()->subDays(30)) ? $agora : $quando;

            $this->gravar([
                'origem' => $item['origem'], 'tipo' => $item['tipo'], 'mensagem' => $item['mensagem'], 'arquivo' => null,
                'tela' => LimpaTexto::tela($item['tela'] ?? null), 'pilha' => LimpaTexto::pilhaDoNavegador($item['pilha'] ?? ''),
            ], [
                'user_id' => $doUsuario ? $user->id : null, 'company_id' => $empresa, 'client_uuid' => $item['id'],
                'aparelho' => self::aparelho($userAgent), 'versao' => $item['versao'] ?? null, 'sem_rede' => (bool) ($item['sem_rede'] ?? false),
            ], $quando);
        });
    }

    /** "Chrome 141, Android": o bastante para reproduzir, sem identificar o aparelho. */
    public static function aparelho(?string $ua): ?string
    {
        if (! $ua) {
            return null;
        }
        $sistema = match (true) {
            str_contains($ua, 'Android') => 'Android',
            (bool) preg_match('/iPhone|iPad/', $ua) => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'outro',
        };
        foreach (['Edge' => 'Edg(?:A|iOS)?', 'Samsung Internet' => 'SamsungBrowser', 'Opera' => 'OPR', 'Firefox' => '(?:Firefox|FxiOS)', 'Chrome' => '(?:Chrome|CriOS)', 'Safari' => 'Version'] as $nome => $padrao) {
            if (preg_match("#{$padrao}/(\d+)#", $ua, $m)) {
                return "{$nome} {$m[1]}, {$sistema}";
            }
        }

        return $sistema;
    }

    private function doServidor(string $tipo, string $mensagem, ?string $arquivo, ?string $pilha): void
    {
        $rota = request()->route();
        $naTela = $rota instanceof \Illuminate\Routing\Route;
        // Do comando só o nome: os argumentos podem ter dados.
        $tela = $naTela ? '/'.ltrim($rota->uri(), '/') : (app()->runningInConsole() ? 'artisan '.Str::before((string) ($_SERVER['argv'][1] ?? ''), ' ') : null);

        $this->gravar(
            ['origem' => $naTela || ! app()->runningInConsole() ? 'servidor' : 'console', 'tipo' => $tipo, 'mensagem' => $mensagem,
                'arquivo' => $arquivo, 'tela' => $naTela ? LimpaTexto::tela($tela) : $tela, 'pilha' => $pilha],
            ['user_id' => Auth::hasUser() ? Auth::id() : null, 'company_id' => $naTela && request()->hasSession() ? CompanyContext::id() : null,
                'metodo' => $naTela ? request()->method() : null, 'aparelho' => $naTela ? self::aparelho(request()->userAgent()) : null],
            Carbon::now()
        );
    }

    private function gravar(array $erro, array $ocorrencia, Carbon $quando): void
    {
        $erro['tipo'] = mb_substr($erro['tipo'], 0, 150);
        $erro['mensagem'] = LimpaTexto::mensagem($erro['mensagem']) ?: 'Sem mensagem';
        $erro['arquivo'] = $erro['arquivo'] === null ? null : mb_substr($erro['arquivo'], 0, 250);
        // Números variam entre ocorrências do mesmo problema.
        $assinatura = hash('sha256', implode('|', [$erro['origem'], $erro['tipo'], preg_replace('/\d+/', '#', $erro['mensagem']), $erro['arquivo'] ?? $erro['tela']]));

        $gravar = fn () => $this->protegido(function () use ($assinatura, $erro, $ocorrencia, $quando) {
            $atual = DB::table('sistema_erros')->where('assinatura', $assinatura)->first();
            if (! $atual) {
                if (! $this->dentroDoLimite("erros:novos:{$erro['origem']}", (int) config('erros.erros_novos_por_hora'), 3600)) {
                    return;
                }
                DB::table('sistema_erros')->insertOrIgnore($erro + ['assinatura' => $assinatura, 'total' => 0, 'primeiro_em' => $quando, 'ultimo_em' => $quando]);
                $atual = DB::table('sistema_erros')->where('assinatura', $assinatura)->first();
            }

            $mudancas = ['total' => DB::raw('total + 1'), 'tela' => $erro['tela']];
            if ($quando->gt(Carbon::parse($atual->ultimo_em))) {
                $mudancas['ultimo_em'] = $quando;
            }
            if ($quando->lt(Carbon::parse($atual->primeiro_em))) {
                $mudancas['primeiro_em'] = $quando;
            }
            // Um erro antigo, que só agora saiu do celular, não reabre o que foi corrigido depois dele.
            if ($atual->situacao === 'resolvido' && $quando->gt(Carbon::parse($atual->resolvido_em))) {
                $mudancas += ['situacao' => 'aberto', 'reaberto_em' => $quando, 'resolvido_em' => null, 'resolvido_por' => null];
            }
            DB::table('sistema_erros')->where('id', $atual->id)->update($mudancas);

            if ($this->dentroDoLimite("erros:{$atual->id}", (int) config('erros.ocorrencias_por_minuto'), 60)) {
                DB::table('sistema_erro_ocorrencias')->insertOrIgnore($ocorrencia + ['erro_id' => $atual->id, 'tela' => $erro['tela'], 'ocorrido_em' => $quando]);
                $corte = DB::table('sistema_erro_ocorrencias')->where('erro_id', $atual->id)->orderByDesc('id')
                    ->skip((int) config('erros.ocorrencias_por_erro'))->value('id');
                if ($corte) {
                    DB::table('sistema_erro_ocorrencias')->where('erro_id', $atual->id)->where('id', '<=', $corte)->delete();
                }
            }
        });

        // Dentro de uma transação que vai ser desfeita, o registro sumiria junto: espera o fim da requisição.
        if (DB::transactionLevel() > 0 && ! app()->runningUnitTests()) {
            app()->terminating($gravar);
        } else {
            $this->gravando = false;
            $gravar();
        }
    }

    private function dentroDoLimite(string $chave, int $maximo, int $segundos): bool
    {
        try {
            return (bool) RateLimiter::attempt($chave, $maximo, fn () => true, $segundos);
        } catch (Throwable) {
            return true; // sem cache, melhor registrar
        }
    }

    /** O primeiro arquivo do próprio sistema, e não o do framework, é onde se procura o problema. */
    private function arquivoDoSistema(Throwable $e): string
    {
        $base = str_replace('\\', '/', base_path()).'/';
        $quadros = [['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()];
        foreach ($quadros as $q) {
            $arquivo = str_replace('\\', '/', $q['file'] ?? '');
            if (str_starts_with($arquivo, $base) && ! str_starts_with($arquivo, $base.'vendor/') && ! str_starts_with($arquivo, $base.'public/') && $arquivo !== $base.'artisan') {
                return Str::after($arquivo, $base).':'.$q['line'];
            }
        }

        return Str::after(str_replace('\\', '/', $e->getFile()), $base).':'.$e->getLine();
    }

    private function protegido(callable $tarefa): void
    {
        if ($this->gravando || ! config('erros.ativo')) {
            return;
        }
        $this->gravando = true;
        try {
            $tarefa();
        } catch (Throwable $e) {
            // Sem Log::error aqui: voltaria para este mesmo registro.
            try {
                logger()->warning('Registro de erros: não foi possível gravar.', ['erro' => class_basename($e)]);
            } catch (Throwable) {
            }
        } finally {
            $this->gravando = false;
        }
    }
}
