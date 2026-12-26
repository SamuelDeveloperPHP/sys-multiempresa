<?php

namespace App\Services\Backup;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Faz, confere, restaura e limpa as cópias de segurança. */
class ServicoBackup
{
    public function __construct(private readonly BancoBackup $banco)
    {
    }

    /** @return array{id: string, resumo: array, avisos: list<string>, externo: string} */
    public function executar(): array
    {
        return $this->registrando('execucao', fn () => $this->comTrava(function (string $temp) {
            $cifra = CifraBackup::daConfiguracao();
            $local = RepositorioBackup::local();
            $usaExterno = (bool) config('backup.externo.disco');
            if ($usaExterno && ! $cifra->ativa()) {
                throw new BackupException('A cópia externa exige BACKUP_CHAVE: os dados não podem sair do servidor sem cifra.');
            }
            $this->exigirEspaco();

            $inicio = microtime(true);
            $momento = Carbon::now()->toImmutable();
            while (isset($local->copias()[$momento->format('Y-m-d_His')])) {
                $momento = $momento->addSecond();
            }
            $id = $momento->format('Y-m-d_His');

            $dump = $this->banco->copiar("{$temp}/banco.sql.gz");
            $cifra->gravar("{$temp}/banco.sql.gz", "{$temp}/banco");
            unlink("{$temp}/banco.sql.gz");

            $avisos = $dump['avisos'];
            $arquivos = $this->guardarArquivos($local, $cifra, $temp, $avisos);

            $this->gravarLista($cifra, $temp, ['tabelas' => $dump['tabelas'], 'arquivos' => $arquivos]);
            $resumo = [
                'versao'           => 1,
                'id'               => $id,
                'criada_em'        => Carbon::now()->toIso8601String(),
                'chave'            => $cifra->impressao(),
                'banco_sha256'     => hash_file('sha256', "{$temp}/banco"),
                'lista_sha256'     => hash_file('sha256', "{$temp}/lista"),
                'banco_bytes'      => filesize("{$temp}/banco"),
                'tabelas'          => count($dump['tabelas']),
                'linhas'           => array_sum(array_column($dump['tabelas'], 'linhas')),
                'arquivos'         => count($arquivos),
                'arquivos_bytes'   => array_sum(array_column($arquivos, 'bytes')),
                'duracao_segundos' => (int) round(microtime(true) - $inicio),
                'avisos'           => $avisos,
            ];
            $this->publicar($local, $temp, $resumo);

            // A cópia local já vale. Falha daqui em diante vira aviso, sem perder o que foi feito.
            $situacaoExterna = 'desligada';
            $externo = null;
            if ($usaExterno) {
                try {
                    $externo = RepositorioBackup::externo();
                    $this->copiarParaExterno($local, $externo, $temp, $resumo, $arquivos);
                    $situacaoExterna = 'ok';
                } catch (\Throwable $e) {
                    report($e);
                    $situacaoExterna = 'falhou';
                    $avisos[] = 'A cópia externa falhou: '.$this->mensagem($e);
                }
            }
            foreach (array_filter([$local, $situacaoExterna === 'ok' ? $externo : null]) as $repositorio) {
                try {
                    $this->limpar($repositorio, $cifra, $temp);
                } catch (\Throwable $e) {
                    report($e);
                    $avisos[] = "A limpeza das cópias antigas ({$repositorio->nome}) falhou: ".$this->mensagem($e);
                }
            }

            return ['id' => $id, 'resumo' => $resumo, 'avisos' => $avisos, 'externo' => $situacaoExterna];
        }));
    }

    /**
     * Confere a cópia: abre cada arquivo, compara os hashes e, com banco de ensaio, restaura de verdade.
     *
     * @return array{id: string, objetos: int, ensaio: bool}
     */
    public function verificar(?string $id = null, bool $externo = false): array
    {
        return $this->registrando('verificacao', fn () => $this->comTrava(function (string $temp) use ($id, $externo) {
            [$repositorio, $cifra, $resumo] = $this->localizar($id, $externo);
            $lista = $this->baixarLista($repositorio, $cifra, $temp, $resumo);

            $gravados = $repositorio->objetos();
            $conferidos = [];
            foreach ($lista['arquivos'] as $arquivo) {
                if (isset($conferidos[$arquivo['hash']])) {
                    continue;
                }
                if (! isset($gravados[$arquivo['hash']])) {
                    throw new BackupException("Falta na cópia o arquivo \"{$arquivo['caminho']}\".");
                }
                $repositorio->baixar(RepositorioBackup::caminhoObjeto($arquivo['hash']), "{$temp}/objeto");
                if ($cifra->abrirPara("{$temp}/objeto", null)['hash'] !== $arquivo['hash']) {
                    throw new BackupException("O arquivo \"{$arquivo['caminho']}\" está corrompido na cópia.");
                }
                $conferidos[$arquivo['hash']] = true;
            }

            $this->baixarBanco($repositorio, $cifra, $temp, $resumo);
            $ensaio = (string) config('backup.banco_ensaio');
            if ($ensaio !== '') {
                $this->banco->ensaiar("{$temp}/banco.sql.gz", $ensaio, $lista['tabelas']);
            }

            return ['id' => $resumo['id'], 'objetos' => count($conferidos), 'ensaio' => $ensaio !== ''];
        }));
    }

    /** Restaura em um banco vazio e/ou em uma pasta vazia. Nunca por cima do que está em uso. */
    public function restaurar(?string $id, ?string $banco, ?string $pasta, bool $externo = false): array
    {
        return $this->comTrava(function (string $temp) use ($id, $banco, $pasta, $externo) {
            [$repositorio, $cifra, $resumo] = $this->localizar($id, $externo);
            $lista = $this->baixarLista($repositorio, $cifra, $temp, $resumo);

            if ($pasta !== null && is_dir($pasta) && (new \FilesystemIterator($pasta))->valid()) {
                throw new BackupException('A pasta de destino não está vazia.');
            }
            // O banco vem antes: se ele falhar, a pasta continua vazia para uma nova tentativa.
            if ($banco !== null) {
                $this->baixarBanco($repositorio, $cifra, $temp, $resumo);
                $this->banco->restaurar("{$temp}/banco.sql.gz", $banco);
            }
            if ($pasta !== null) {
                File::ensureDirectoryExists($pasta);
                foreach ($lista['arquivos'] as $arquivo) {
                    // No Windows, "\\" e ":" também mudam de pasta; no Linux são nomes comuns.
                    if (preg_match(PHP_OS_FAMILY === 'Windows' ? '#(^|[/\\\\])\.\.([/\\\\]|$)|^[/\\\\]|:#' : '#(^|/)\.\.(/|$)|^/#', $arquivo['caminho'])) {
                        throw new BackupException('A cópia tem um caminho de arquivo inválido.');
                    }
                    $destino = $pasta.'/'.$arquivo['caminho'];
                    File::ensureDirectoryExists(dirname($destino));
                    $repositorio->baixar(RepositorioBackup::caminhoObjeto($arquivo['hash']), "{$temp}/objeto");
                    if ($cifra->abrirPara("{$temp}/objeto", $destino)['hash'] !== $arquivo['hash']) {
                        throw new BackupException("O arquivo \"{$arquivo['caminho']}\" está corrompido na cópia.");
                    }
                    touch($destino, $arquivo['modificado']);
                }
            }

            return $resumo;
        });
    }

    /** @return list<string> problemas de atraso; vazio quando está tudo em dia */
    public function pendencias(bool $consultarExterno = true): array
    {
        $problemas = [];
        $horas = (int) config('backup.atraso_horas');
        $repositorios = ['do servidor' => fn () => RepositorioBackup::local()];
        if ($consultarExterno && config('backup.externo.disco')) {
            $repositorios['externa'] = fn () => RepositorioBackup::externo();
        }
        foreach ($repositorios as $nome => $abrir) {
            try {
                $ultima = array_key_first($abrir()->copias());
                if ($ultima === null) {
                    $problemas[] = "Não há nenhuma cópia {$nome}.";
                } elseif (Carbon::createFromFormat('Y-m-d_His', $ultima)->lt(Carbon::now()->subHours($horas))) {
                    $problemas[] = "A última cópia {$nome} é de ".RepositorioBackup::dataLegivel($ultima).'.';
                }
            } catch (\Throwable $e) {
                $problemas[] = "Não foi possível consultar a cópia {$nome}: ".$this->mensagem($e);
            }
        }

        $verificacao = $this->estado()['verificacao'] ?? null;
        $limite = Carbon::now()->subDays((int) config('backup.verificacao_atraso_dias'));
        if (! $verificacao || Carbon::parse($verificacao['ultimo_sucesso'] ?? '2000-01-01')->lt($limite)) {
            $problemas[] = 'Nenhuma cópia foi conferida com sucesso nos últimos '.config('backup.verificacao_atraso_dias').' dias.';
        }

        return $problemas;
    }

    /** Situação da última execução e da última conferência. */
    public function estado(): array
    {
        $arquivo = config('backup.pasta').'/estado.json';

        return is_file($arquivo) ? (json_decode((string) file_get_contents($arquivo), true) ?: []) : [];
    }

    /** Mensagem segura para e-mail e tela: detalhes de erro inesperado ficam só no log. */
    public function mensagem(\Throwable $e): string
    {
        return $e instanceof BackupException ? $e->getMessage() : 'erro inesperado ('.class_basename($e).'). Veja o log do sistema.';
    }

    /**
     * @param  list<string>  $avisos
     * @return list<array{caminho: string, hash: string, bytes: int, gravado: int, modificado: int}>
     */
    private function guardarArquivos(RepositorioBackup $local, CifraBackup $cifra, string $temp, array &$avisos): array
    {
        $gravados = $local->objetos();
        $anteriores = $this->arquivosDaUltimaCopia($local, $cifra, $temp);
        $arquivos = [];
        foreach ((array) config('backup.arquivos') as $rotulo => $raiz) {
            foreach ($this->percorrerPasta($raiz, $rotulo) as $caminho => $real) {
                if (! mb_check_encoding($caminho, 'UTF-8')) {
                    throw new BackupException('Há um arquivo com nome em codificação antiga (não UTF-8) em "'.$rotulo.'". Renomeie-o para o backup continuar.');
                }
                clearstatcache(true, $real);
                $bytes = @filesize($real);
                $modificado = @filemtime($real);
                $antes = $anteriores[$caminho] ?? null;
                // Mesmo tamanho e data da última cópia, com o conteúdo ainda guardado: não lê de novo.
                if ($antes && $antes['bytes'] === $bytes && $antes['modificado'] === $modificado
                    && ($gravados[$antes['hash']] ?? null) === $antes['gravado']) {
                    $arquivos[] = $antes;
                    continue;
                }
                try {
                    $lido = $cifra->gravar($real, "{$temp}/objeto");
                } catch (BackupException $e) {
                    if (is_file($real)) {
                        throw $e;
                    }
                    $avisos[] = "O arquivo \"{$caminho}\" foi apagado durante a cópia.";
                    continue;
                }
                clearstatcache(true, "{$temp}/objeto");
                $gravado = filesize("{$temp}/objeto");
                if (($gravados[$lido['hash']] ?? null) !== $gravado) {
                    $local->enviar("{$temp}/objeto", RepositorioBackup::caminhoObjeto($lido['hash']));
                    $gravados[$lido['hash']] = $gravado;
                }
                $arquivos[] = ['caminho' => $caminho, 'hash' => $lido['hash'], 'bytes' => $lido['bytes'],
                    'gravado' => $gravado, 'modificado' => (int) $modificado];
            }
        }

        return $arquivos;
    }

    /**
     * Segue atalhos de pasta (comuns em servidores com releases) sem entrar em ciclo.
     *
     * @return \Generator<string, string> caminho na cópia => caminho real
     */
    private function percorrerPasta(string $pasta, string $rotulo, array $acima = []): \Generator
    {
        $real = realpath($pasta);
        if ($real === false || in_array($real, $acima, true) || $real === realpath((string) config('backup.pasta'))
            || in_array($rotulo, (array) config('backup.ignorar'), true)) {
            return;
        }
        $itens = @scandir($real);
        if ($itens === false) {
            throw new BackupException("Sem permissão para ler a pasta \"{$rotulo}\".");
        }
        foreach (array_diff($itens, ['.', '..', '.gitignore']) as $item) {
            $caminho = $real.DIRECTORY_SEPARATOR.$item;
            if (is_dir($caminho)) {
                yield from $this->percorrerPasta($caminho, "{$rotulo}/{$item}", [...$acima, $real]);
            } elseif (is_file($caminho)) {
                yield "{$rotulo}/{$item}" => $caminho;
            }
        }
    }

    private function arquivosDaUltimaCopia(RepositorioBackup $local, CifraBackup $cifra, string $temp): array
    {
        foreach ($local->copias() as $resumo) {
            if ($resumo['chave'] !== $cifra->impressao()) {
                return []; // trocou a chave: tudo é cifrado de novo
            }
            try {
                return array_column($this->baixarLista($local, $cifra, $temp, $resumo)['arquivos'], null, 'caminho');
            } catch (BackupException) {
                return [];
            }
        }

        return [];
    }

    private function publicar(RepositorioBackup $repositorio, string $temp, array $resumo): void
    {
        $repositorio->enviar("{$temp}/banco", "copias/{$resumo['id']}/banco.sql.gz");
        $repositorio->enviar("{$temp}/lista", "copias/{$resumo['id']}/arquivos.json.gz");
        $repositorio->escrever("copias/{$resumo['id']}/resumo.json", json_encode($resumo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function copiarParaExterno(RepositorioBackup $local, RepositorioBackup $externo, string $temp, array $resumo, array $arquivos): void
    {
        $gravados = $externo->objetos();
        foreach ($arquivos as $arquivo) {
            if (($gravados[$arquivo['hash']] ?? null) === $arquivo['gravado']) {
                continue;
            }
            $caminho = RepositorioBackup::caminhoObjeto($arquivo['hash']);
            $local->baixar($caminho, "{$temp}/objeto");
            $externo->enviar("{$temp}/objeto", $caminho);
            $gravados[$arquivo['hash']] = $arquivo['gravado'];
        }
        $this->publicar($externo, $temp, $resumo);
    }

    /** Cada destino decide pela própria lista: perder a pasta local não apaga a cópia externa. */
    private function limpar(RepositorioBackup $repositorio, CifraBackup $cifra, string $temp): void
    {
        $manter = (array) config('backup.manter');
        $copias = $repositorio->copias();
        $ficam = RetencaoBackup::manter(array_keys($copias), $manter['dias'], $manter['semanas'], $manter['meses']);

        // Lê as listas antes de apagar qualquer coisa. Se uma não abrir, nenhum conteúdo é removido.
        $usados = [];
        $podeRemover = true;
        foreach ($ficam as $id) {
            try {
                foreach ($this->baixarLista($repositorio, $cifra, $temp, $copias[$id])['arquivos'] as $arquivo) {
                    $usados[$arquivo['hash']] = true;
                }
            } catch (BackupException $e) {
                $podeRemover = false;
                Log::warning('Backup: limpeza de conteúdo adiada, há cópia que não abre com a chave atual.', ['copia' => $id]);
            }
        }
        foreach ([...array_diff(array_keys($copias), $ficam), ...$repositorio->abandonadas()] as $id) {
            $repositorio->excluirCopia($id);
        }
        if ($podeRemover) {
            foreach (array_keys(array_diff_key($repositorio->objetos(), $usados)) as $hash) {
                $repositorio->excluirObjeto((string) $hash);
            }
        }
    }

    /** @return array{0: RepositorioBackup, 1: CifraBackup, 2: array} */
    private function localizar(?string $id, bool $externo): array
    {
        $repositorio = $externo ? RepositorioBackup::externo() : RepositorioBackup::local();
        if (! $repositorio) {
            throw new BackupException('A cópia externa não está configurada (BACKUP_EXTERNO_DISCO).');
        }
        $copias = $repositorio->copias();
        $id ??= array_key_first($copias);
        if ($id === null || ! isset($copias[$id])) {
            throw new BackupException($id === null ? 'Não há nenhuma cópia.' : "Cópia \"{$id}\" não encontrada.");
        }
        $cifra = CifraBackup::daConfiguracao();
        if ($copias[$id]['chave'] !== $cifra->impressao()) {
            throw new BackupException('Esta cópia foi feita com outra BACKUP_CHAVE. Coloque no .env a chave usada na época.');
        }

        return [$repositorio, $cifra, $copias[$id]];
    }

    private function gravarLista(CifraBackup $cifra, string $temp, array $lista): void
    {
        file_put_contents("{$temp}/lista.gz", gzencode(json_encode($lista, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
        $cifra->gravar("{$temp}/lista.gz", "{$temp}/lista");
    }

    /** @return array{tabelas: array, arquivos: list<array>} */
    private function baixarLista(RepositorioBackup $repositorio, CifraBackup $cifra, string $temp, array $resumo): array
    {
        $repositorio->baixar("copias/{$resumo['id']}/arquivos.json.gz", "{$temp}/lista-lida");
        if (hash_file('sha256', "{$temp}/lista-lida") !== $resumo['lista_sha256']) {
            throw new BackupException("A lista de arquivos da cópia {$resumo['id']} está corrompida.");
        }
        $cifra->abrirPara("{$temp}/lista-lida", "{$temp}/lista-lida.gz");

        return json_decode((string) gzdecode((string) file_get_contents("{$temp}/lista-lida.gz")), true, 512, JSON_THROW_ON_ERROR);
    }

    private function baixarBanco(RepositorioBackup $repositorio, CifraBackup $cifra, string $temp, array $resumo): void
    {
        $repositorio->baixar("copias/{$resumo['id']}/banco.sql.gz", "{$temp}/banco");
        if (hash_file('sha256', "{$temp}/banco") !== $resumo['banco_sha256']) {
            throw new BackupException("O banco da cópia {$resumo['id']} está corrompido.");
        }
        $cifra->abrirPara("{$temp}/banco", "{$temp}/banco.sql.gz");
    }

    private function exigirEspaco(): void
    {
        $livre = @disk_free_space((string) config('backup.pasta'));
        $minimo = (int) config('backup.espaco_minimo_mb');
        if ($livre !== false && $livre < $minimo * 1048576) {
            throw new BackupException("Há menos de {$minimo} MB livres no disco do backup.");
        }
    }

    /** Uma operação por vez, com pasta temporária própria que sempre é apagada. */
    private function comTrava(callable $tarefa): mixed
    {
        RepositorioBackup::local(); // garante a pasta
        $pasta = (string) config('backup.pasta');
        $trava = @fopen("{$pasta}/trava", 'c');
        if (! $trava) {
            throw new BackupException('Sem permissão para gravar na pasta do backup.');
        }
        try {
            if (! flock($trava, LOCK_EX | LOCK_NB)) {
                throw new BackupException('Já há uma operação de backup em andamento.');
            }
            File::deleteDirectory("{$pasta}/temp"); // sobra de uma execução interrompida
            $temp = "{$pasta}/temp/".Str::random(12);
            File::makeDirectory($temp, 0700, true);
            try {
                return $tarefa($temp);
            } finally {
                File::deleteDirectory("{$pasta}/temp");
            }
        } finally {
            fclose($trava);
        }
    }

    private function registrando(string $tipo, callable $tarefa): mixed
    {
        $inicio = Carbon::now()->toIso8601String();
        try {
            $resultado = $tarefa();
            $this->anotar($tipo, ['ok' => true, 'inicio' => $inicio, 'ultimo_sucesso' => Carbon::now()->toIso8601String(),
                'copia' => $resultado['id'], 'externo' => $resultado['externo'] ?? null, 'erro' => null]);

            return $resultado;
        } catch (\Throwable $e) {
            $this->anotar($tipo, ['ok' => false, 'inicio' => $inicio, 'erro' => $this->mensagem($e)]);
            throw $e;
        }
    }

    private function anotar(string $tipo, array $dados): void
    {
        $estado = $this->estado();
        $estado[$tipo] = array_merge($estado[$tipo] ?? [], $dados);
        @file_put_contents(config('backup.pasta').'/estado.json', json_encode($estado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
