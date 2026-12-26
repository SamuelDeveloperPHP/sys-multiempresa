<?php

namespace App\Services\Saude;

use App\Services\Backup\RepositorioBackup;
use App\Services\Backup\ServicoBackup;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reúne as verificações do sistema. Só lê: nenhuma delas corrige ou altera dados.
 * Os dados são do servidor inteiro, e não de uma empresa.
 */
class PainelSaude
{
    public const OK = 'ok';
    public const ATENCAO = 'atencao';
    public const CRITICO = 'critico';
    public const DESLIGADO = 'desligado';

    private const TITULOS = [
        'banco'        => 'Banco de dados',
        'agendador'    => 'Agendador (cron)',
        'backup'       => 'Backup',
        'disco'        => 'Espaço em disco',
        'romaneios'    => 'Entrega de romaneios',
        'fila'         => 'Fila de tarefas internas',
        'erros'        => 'Erros do sistema',
        'gravacao'     => 'Gravação de arquivos',
        'configuracao' => 'Configuração de produção',
    ];

    public function __construct(private readonly ServicoBackup $backup)
    {
    }

    /** @return list<array{id: string, titulo: string, situacao: string, resumo: string, detalhes: list<string>, acao: ?string}> */
    public function verificar(): array
    {
        $resultado = [];
        foreach (self::TITULOS as $id => $titulo) {
            try {
                $r = $this->{$id}();
            } catch (\Throwable $e) {
                report($e);
                $r = $this->item(self::CRITICO, 'Não foi possível verificar.', ['Erro: '.class_basename($e).'. Detalhes no log do sistema.']);
            }
            $resultado[] = ['id' => $id, 'titulo' => $titulo] + $r;
        }

        return $resultado;
    }

    /** @param list<array{situacao: string}> $itens */
    public static function pior(array $itens): string
    {
        $situacoes = array_column($itens, 'situacao');

        return match (true) {
            in_array(self::CRITICO, $situacoes, true) => self::CRITICO,
            in_array(self::ATENCAO, $situacoes, true) => self::ATENCAO,
            default => self::OK,
        };
    }

    /** @return list<array{comando: string, situacao: string, texto: string, ultimo_inicio: ?string, ultimo_sucesso: ?string, proxima: string}> */
    public function tarefas(): array
    {
        // Nas telas o agendamento não vem carregado; o kernel do console lê routes/console.php.
        app(Kernel::class)->bootstrap();
        $registros = DB::table('sistema_tarefas')->get()->keyBy('comando');

        return array_map(function ($tarefa) use ($registros) {
            $comando = RegistroTarefas::nome($tarefa);
            $registro = $registros->get($comando);
            $cron = new CronExpression($tarefa->expression);
            $fuso = $tarefa->timezone ?: config('app.timezone');
            $fuso = $fuso instanceof \DateTimeZone ? $fuso->getName() : $fuso;
            // O último horário que, já descontada a tolerância, a tarefa tinha de ter cumprido.
            $devida = Carbon::instance($cron->getPreviousRunDate(
                Carbon::now()->subMinutes((int) config('saude.tarefa_tolerancia_min')), 0, true, $fuso));
            $em = fn (string $coluna) => $registro?->{$coluna} ? Carbon::parse($registro->{$coluna}) : null;
            [$inicio, $sucesso, $falha] = [$em('ultimo_inicio'), $em('ultimo_sucesso'), $em('ultima_falha')];
            $fim = max($sucesso, $falha);

            [$situacao, $texto] = match (true) {
                str_starts_with($comando, 'backup:') && ! config('backup.ativo') => [self::DESLIGADO, 'Desligada neste ambiente'],
                $inicio && (! $fim || $fim->lt($inicio)) => $inicio->lt(Carbon::now()->subMinutes((int) config('saude.tarefa_maximo_min')))
                    ? [self::ATENCAO, 'Começou e não terminou'] : [self::OK, 'Em andamento'],
                // Conhecida antes do horário e, mesmo assim, não rodou.
                $registro && $em('created_at')->lt($devida) && (! $fim || $fim->lt($devida->copy()->subMinute())) => [self::CRITICO, 'Atrasada'],
                ! $fim => [self::DESLIGADO, 'Aguardando o primeiro horário'],
                $falha && (! $sucesso || $falha->gt($sucesso)) => [self::ATENCAO, 'Falhou na última vez'],
                default => [self::OK, 'Em dia'],
            };

            return [
                'comando'        => $comando,
                'situacao'       => $situacao,
                'texto'          => $texto,
                'ultimo_inicio'  => self::data($registro?->ultimo_inicio),
                'ultimo_sucesso' => self::data($registro?->ultimo_sucesso),
                'proxima'        => self::data($cron->getNextRunDate(Carbon::now(), 0, false, $fuso)),
            ];
        }, app(Schedule::class)->events());
    }

    /** Horário de Brasília, como o pessoal lê. */
    public static function data(mixed $quando): ?string
    {
        return $quando === null ? null : Carbon::parse($quando)->timezone('America/Sao_Paulo')->format('d/m/Y H:i');
    }

    private function banco(): array
    {
        $inicio = microtime(true);
        DB::select('SELECT 1');
        $ms = (int) round((microtime(true) - $inicio) * 1000);

        $aplicadas = DB::table('migrations')->pluck('migration')->all();
        $pendentes = array_values(array_diff(array_map(fn ($f) => $f->getFilenameWithoutExtension(), File::files(database_path('migrations'))), $aplicadas));
        if ($pendentes) {
            return $this->item(self::CRITICO, count($pendentes).' migração(ões) pendente(s).', array_slice($pendentes, 0, 10),
                'Faça um backup e rode "php artisan migrate --force" no servidor.');
        }

        return $this->item($ms > 500 ? self::ATENCAO : self::OK, "Respondeu em {$ms} ms, com todas as migrações aplicadas.");
    }

    private function agendador(): array
    {
        $ultimo = DB::table('sistema_tarefas')->max('ultimo_inicio');
        $acao = 'Confira o cron do servidor (docs/DEPLOY.md, item 7). Sem ele, o romaneio aprovado não chega ao motorista e o backup não roda.';
        if (! $ultimo) {
            return $this->item(self::CRITICO, 'Nenhuma tarefa agendada rodou até agora.', [], $acao);
        }
        $quando = Carbon::parse($ultimo);
        if ($quando->lt(Carbon::now()->subMinutes((int) config('saude.tarefa_tolerancia_min')))) {
            return $this->item(self::CRITICO, 'Parado desde '.self::data($ultimo).'.', [], $acao);
        }
        $tarefas = $this->tarefas();
        $problemas = array_values(array_filter($tarefas, fn ($t) => in_array($t['situacao'], [self::ATENCAO, self::CRITICO], true)));

        return $this->item(self::pior($tarefas), ($problemas ? 'O agendador roda, mas há tarefa com problema.' : 'Rodando.').' Última tarefa em '.self::data($ultimo).'.',
            array_map(fn ($t) => "{$t['comando']}: ".Str::lcfirst($t['texto']), $problemas),
            $problemas ? 'Rode "php artisan" com o nome da tarefa no servidor para ver o erro.' : null);
    }

    private function backup(): array
    {
        if (! config('backup.ativo')) {
            return $this->item(app()->isProduction() ? self::CRITICO : self::DESLIGADO, 'Desligado neste ambiente.', [],
                app()->isProduction() ? 'Retire BACKUP_ATIVO=false do .env.' : null);
        }
        $problemas = $this->backup->pendencias(consultarExterno: false);
        $estado = $this->backup->estado();
        $execucao = $estado['execucao'] ?? null;
        if ($execucao && ! $execucao['ok']) {
            $problemas[] = 'A última execução falhou: '.$execucao['erro'];
        }

        $avisos = [];
        if (! config('backup.externo.disco')) {
            $avisos[] = 'Sem cópia externa: se o servidor for perdido, o backup vai junto.';
        } elseif (($execucao['externo'] ?? null) === 'falhou') {
            $problemas[] = 'O último envio da cópia externa falhou.';
        }
        if (! config('backup.chave')) {
            $avisos[] = 'A cópia não está cifrada (BACKUP_CHAVE vazia).';
        }
        $ultima = array_key_first(RepositorioBackup::local()->copias());

        return $this->item($problemas ? self::CRITICO : ($avisos ? self::ATENCAO : self::OK),
            $ultima ? 'Última cópia em '.RepositorioBackup::dataLegivel($ultima).'.' : 'Nenhuma cópia.',
            [...$problemas, ...$avisos], $problemas || $avisos ? 'Siga docs/backup-restauracao.md.' : null);
    }

    private function disco(): array
    {
        $situacao = self::OK;
        $partes = [];
        $pastas = ['Sistema' => storage_path()];
        if (is_dir((string) config('backup.pasta'))) {
            $pastas['Backup'] = config('backup.pasta');
        }
        foreach ($pastas as $nome => $pasta) {
            // Algumas hospedagens desligam esta função.
            $livre = function_exists('disk_free_space') ? @disk_free_space($pasta) : false;
            if ($livre === false) {
                return $this->item(self::ATENCAO, 'O servidor não informa o espaço livre.', [], 'Confira a cota no painel da hospedagem.');
            }
            $mb = $livre / 1048576;
            $situacao = match (true) {
                $mb < config('saude.disco_critico_mb') => self::CRITICO,
                $mb < config('saude.disco_atencao_mb') && $situacao !== self::CRITICO => self::ATENCAO,
                default => $situacao,
            };
            $partes[] = $nome.': '.number_format($mb / 1024, 1, ',', '.').' GB livres';
        }

        return $this->item($situacao, implode('. ', array_unique($partes)).'.', [],
            $situacao === self::OK ? null : 'Libere espaço. Em hospedagem compartilhada, confira também a cota da conta.');
    }

    private function romaneios(): array
    {
        $limite = Carbon::now()->subMinutes((int) config('saude.fila_atraso_min'));
        $parados = DB::table('romaneio_outbox')->where('status', 'pending')->where('created_at', '<', $limite)->count();
        $falhos = DB::table('romaneio_outbox')->where('status', 'failed')->count();
        if (! $parados && ! $falhos) {
            return $this->item(self::OK, 'Nenhum romaneio aprovado esperando entrega.');
        }

        return $this->item(self::CRITICO, 'Há romaneio aprovado que não chegou ao motorista.', array_values(array_filter([
            $parados ? "{$parados} esperando há mais de ".config('saude.fila_atraso_min').' minutos.' : null,
            $falhos ? "{$falhos} com as tentativas esgotadas." : null,
        ])), 'Corrija a causa no log e rode "php artisan romaneios:processar-outbox --retry-failed".');
    }

    private function fila(): array
    {
        $conexao = config('queue.default');
        if (config("queue.connections.{$conexao}.driver") !== 'database' || ! Schema::hasTable('jobs')) {
            return $this->item(self::DESLIGADO, "A fila \"{$conexao}\" não é acompanhada por este painel.");
        }
        $limite = Carbon::now()->subMinutes((int) config('saude.fila_atraso_min'))->getTimestamp();
        $parados = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', $limite)->count();
        $falhos = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->where('failed_at', '>', Carbon::now()->subDays(7))->count() : 0;
        if (! $parados && ! $falhos) {
            return $this->item(self::OK, 'Sem tarefas paradas ou com falha nos últimos 7 dias.');
        }

        return $this->item(self::ATENCAO, 'Há tarefas internas paradas ou com falha.', array_values(array_filter([
            $parados ? "{$parados} parada(s) há mais de ".config('saude.fila_atraso_min').' minutos.' : null,
            $falhos ? "{$falhos} com falha nos últimos 7 dias." : null,
        ])), $parados ? 'Confira o queue worker (docs/DEPLOY.md, item 8).' : 'Veja com "php artisan queue:failed".');
    }

    private function erros(): array
    {
        if (! config('erros.ativo')) {
            return $this->item(self::DESLIGADO, 'O registro de erros está desligado.');
        }
        $novos = DB::table('sistema_erros')->where('situacao', 'aberto')->where('ultimo_em', '>', Carbon::now()->subDay())->count();
        $naHora = DB::table('sistema_erro_ocorrencias')->where('ocorrido_em', '>', Carbon::now()->subHour())->count();
        if (! $novos) {
            return $this->item(self::OK, 'Nenhum erro em aberto nas últimas 24 horas.');
        }

        return $this->item($naHora >= config('erros.critico_por_hora') ? self::CRITICO : self::ATENCAO,
            "{$novos} erro(s) em aberto nas últimas 24 horas.", $naHora ? ["{$naHora} ocorrência(s) na última hora."] : [],
            'Veja em Configurações do Sistema > Erros do sistema.');
    }

    private function gravacao(): array
    {
        $problemas = [];
        foreach (['storage/app/private' => storage_path('app/private'), 'storage/app/public' => storage_path('app/public'),
            'storage/logs' => storage_path('logs'), 'storage/framework/views' => storage_path('framework/views')] as $nome => $pasta) {
            if (! is_dir($pasta) || ! is_writable($pasta)) {
                $problemas[] = "Sem gravação em {$nome}.";
            }
        }
        // Chave única: duas verificações ao mesmo tempo não se atrapalham.
        $prova = 'saude.prova.'.Str::random(12);
        Cache::put($prova, 1, 60);
        if (! Cache::pull($prova)) {
            $problemas[] = 'O cache não guarda valores.';
        }

        return $problemas
            ? $this->item(self::CRITICO, 'Há pastas ou cache sem gravação.', $problemas, 'Ajuste as permissões (docs/DEPLOY.md, item 3).')
            : $this->item(self::OK, 'Pastas e cache aceitam gravação.');
    }

    private function configuracao(): array
    {
        if (! app()->isProduction()) {
            return $this->item(self::DESLIGADO, 'Só é conferida em produção (ambiente atual: '.app()->environment().').');
        }
        $graves = array_keys(array_filter([
            'APP_DEBUG está ligado e mostra dados internos em caso de erro.' => (bool) config('app.debug'),
            'APP_URL não usa HTTPS. Sem ele o app do motorista não funciona sem rede.' => ! str_starts_with((string) config('app.url'), 'https://'),
            'SESSION_SECURE_COOKIE está desligado.' => ! config('session.secure'),
        ]));
        $leves = array_keys(array_filter([
            'O e-mail não está configurado: nenhum aviso chega.' => in_array(config('mail.default'), ['log', 'array'], true),
            'LOG_LEVEL=debug grava dados demais no log.' => $this->logEmDebug(),
            'A configuração não está em cache ("php artisan config:cache").' => ! app()->configurationIsCached(),
        ]));

        return $this->item($graves ? self::CRITICO : ($leves ? self::ATENCAO : self::OK),
            $graves || $leves ? 'Há ajustes a fazer no .env.' : 'Configuração segura.', [...$graves, ...$leves],
            $graves || $leves ? 'Siga docs/DEPLOY.md, item 2, e rode "php artisan config:cache".' : null);
    }

    private function logEmDebug(): bool
    {
        $canal = config('logging.default');
        $canais = config("logging.channels.{$canal}.driver") === 'stack' ? (array) config("logging.channels.{$canal}.channels") : [$canal];

        return collect($canais)->contains(fn ($c) => config("logging.channels.{$c}.level") === 'debug');
    }

    /** @param list<string> $detalhes */
    private function item(string $situacao, string $resumo, array $detalhes = [], ?string $acao = null): array
    {
        return compact('situacao', 'resumo', 'detalhes', 'acao');
    }
}
