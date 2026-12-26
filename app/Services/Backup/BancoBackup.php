<?php

namespace App\Services\Backup;

use Illuminate\Support\ConfigurationUrlParser;
use PDO;

/**
 * Copia e restaura o banco só com PHP: hospedagem compartilhada nem sempre tem o mysqldump.
 *
 * O arquivo é SQL comum compactado, que também abre no cliente "mysql" e no phpMyAdmin.
 * Cada comando termina em uma linha própria com a marca FIM, usada pela restauração.
 */
class BancoBackup
{
    private const FIM = '-- @@FIM@@';
    private const LOTE_BYTES = 524288;
    private const TABELA_ENSAIO = '_backup_ensaio';

    /**
     * @return array{tabelas: array<string, array{linhas: int, hash: string}>, avisos: list<string>}
     */
    public function copiar(string $destinoGz): array
    {
        $gz = @gzopen($destinoGz, 'wb6');
        if ($gz === false) {
            throw new BackupException('Não foi possível gravar a cópia do banco.');
        }
        try {
            return $this->percorrer($this->conectar(), function (string $sql, bool $corpo = false) use ($gz) {
                $texto = $corpo ? "DELIMITER ;;\n{$sql};;\nDELIMITER ;\n" : "{$sql};\n";
                $texto .= self::FIM."\n";
                if (@gzwrite($gz, $texto) !== strlen($texto)) {
                    throw new BackupException('Falha ao gravar a cópia do banco. Confira o espaço em disco.');
                }
            });
        } finally {
            gzclose($gz);
        }
    }

    /** Restaura em um banco vazio. Nunca escreve no banco em uso. */
    public function restaurar(string $origemGz, string $banco): void
    {
        $pdo = $this->conectarDestino($banco);
        if ($this->tabelas($pdo)) {
            throw new BackupException("O banco \"{$banco}\" não está vazio. A restauração só aceita banco vazio.");
        }
        $this->importar($pdo, $origemGz);
    }

    /**
     * Restaura no banco de ensaio, compara tabela por tabela com o que foi copiado e o esvazia.
     *
     * @param  array<string, array{linhas: int, hash: string}>  $esperado
     */
    public function ensaiar(string $origemGz, string $banco, array $esperado): void
    {
        $pdo = $this->conectarDestino($banco);
        $existentes = $this->tabelas($pdo);
        // Só esvazia o que o próprio ensaio criou: a marca é a primeira tabela gravada.
        if ($existentes && ! isset($existentes[self::TABELA_ENSAIO])) {
            throw new BackupException("O banco de ensaio \"{$banco}\" tem tabelas que não são do ensaio. Use um banco vazio.");
        }
        $this->esvaziar($pdo, $existentes);
        $pdo->exec('CREATE TABLE '.$this->nome(self::TABELA_ENSAIO).' (id INT PRIMARY KEY)');
        try {
            $this->importar($pdo, $origemGz);
            $obtido = $this->percorrer($this->conectar($banco), fn () => null, [self::TABELA_ENSAIO])['tabelas'];
            ksort($esperado);
            ksort($obtido);
            if (array_keys($esperado) !== array_keys($obtido)) {
                throw new BackupException('A restauração de ensaio não trouxe todas as tabelas.');
            }
            foreach ($esperado as $tabela => $dados) {
                if ($dados != $obtido[$tabela]) {
                    throw new BackupException("A restauração de ensaio divergiu na tabela \"{$tabela}\".");
                }
            }
        } finally {
            $this->esvaziar($pdo, $this->tabelas($pdo));
        }
    }

    /**
     * Lê o banco inteiro em um único instante e entrega os comandos SQL.
     *
     * @param  callable(string, bool=): mixed  $emitir
     * @param  list<string>  $ignorar
     */
    private function percorrer(PDO $pdo, callable $emitir, array $ignorar = []): array
    {
        $pdo->exec("SET SESSION sql_mode = '', time_zone = '+00:00'");
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        foreach (['SET NAMES utf8mb4', "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'", "SET SESSION time_zone = '+00:00'",
            'SET SESSION foreign_key_checks = 0', 'SET SESSION unique_checks = 0'] as $sql) {
            $emitir($sql);
        }

        $avisos = [];
        $resultado = [];
        $visoes = [];
        foreach ($this->tabelas($pdo) as $tabela => $info) {
            if (in_array($tabela, $ignorar, true)) {
                continue;
            }
            if ($info['tipo'] === 'VIEW') {
                $visoes[] = $tabela;
                continue;
            }
            if (strcasecmp((string) $info['motor'], 'InnoDB') !== 0) {
                $avisos[] = "A tabela \"{$tabela}\" usa {$info['motor']} e pode ser copiada com alteração em andamento.";
            }
            $emitir($this->consultar($pdo, 'SHOW CREATE TABLE '.$this->nome($tabela))[0]['Create Table']);
            $resultado[$tabela] = $this->copiarLinhas($pdo, $tabela, $emitir);
        }
        foreach ($visoes as $visao) {
            $criar = $this->consultar($pdo, 'SHOW CREATE VIEW '.$this->nome($visao))[0]['Create View'];
            $emitir($this->semDono($criar));
        }
        foreach ($this->consultar($pdo, 'SHOW TRIGGERS') as $gatilho) {
            $criar = $this->consultar($pdo, 'SHOW CREATE TRIGGER '.$this->nome($gatilho['Trigger']))[0]['SQL Original Statement'];
            $emitir($this->semDono($criar), true);
        }
        $rotinas = $this->consultar($pdo, 'SELECT COUNT(*) AS total FROM information_schema.routines WHERE routine_schema = DATABASE()');
        if ((int) $rotinas[0]['total'] > 0) {
            $avisos[] = 'O banco tem procedures ou functions, que não entram na cópia.';
        }
        $pdo->exec('COMMIT');

        return ['tabelas' => $resultado, 'avisos' => $avisos];
    }

    /** @return array{linhas: int, hash: string} */
    private function copiarLinhas(PDO $pdo, string $tabela, callable $emitir): array
    {
        $colunas = $this->consultar($pdo, 'SELECT column_name AS nome, data_type AS tipo FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = '.$pdo->quote($tabela)."
            AND COALESCE(generation_expression, '') = '' ORDER BY ordinal_position");
        $binarios = ['bit', 'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'geometry', 'point',
            'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geomcollection', 'geometrycollection'];
        $emHexa = [];
        $selecao = [];
        foreach ($colunas as $i => $coluna) {
            $nome = $this->nome($coluna['nome']);
            $emHexa[$i] = in_array(strtolower($coluna['tipo']), $binarios, true);
            $selecao[] = $emHexa[$i] ? "HEX({$nome})" : $nome;
        }
        $inicio = 'INSERT INTO '.$this->nome($tabela).' ('.implode(', ', array_map(fn ($c) => $this->nome($c['nome']), $colunas)).') VALUES ';

        $linhas = 0;
        $lote = '';
        // A soma (XOR) dos hashes das linhas não depende da ordem em que o banco as devolve.
        $soma = str_repeat("\0", 32);
        $consulta = $pdo->query('SELECT '.implode(', ', $selecao).' FROM '.$this->nome($tabela), PDO::FETCH_NUM);
        foreach ($consulta as $linha) {
            $valores = [];
            foreach ($linha as $i => $valor) {
                $valores[] = match (true) {
                    $valor === null => 'NULL',
                    $emHexa[$i]     => $valor === '' ? "''" : '0x'.$valor,
                    default         => $pdo->quote((string) $valor),
                };
            }
            $texto = '('.implode(',', $valores).')';
            $soma ^= hash('sha256', $texto, true);
            $linhas++;
            if ($lote !== '' && strlen($lote) + strlen($texto) > self::LOTE_BYTES) {
                $emitir($inicio.$lote);
                $lote = '';
            }
            $lote .= ($lote === '' ? '' : ',').$texto;
        }
        $consulta->closeCursor();
        if ($lote !== '') {
            $emitir($inicio.$lote);
        }

        return ['linhas' => $linhas, 'hash' => bin2hex($soma)];
    }

    private function importar(PDO $pdo, string $origemGz): void
    {
        $gz = @gzopen($origemGz, 'rb');
        if ($gz === false) {
            throw new BackupException('Não foi possível abrir a cópia do banco.');
        }
        try {
            $comando = '';
            $visoes = [];
            while (($linha = gzgets($gz)) !== false) {
                if (rtrim($linha, "\r\n") !== self::FIM) {
                    $comando .= $linha;
                    continue;
                }
                if (str_starts_with($comando, "DELIMITER ;;\n")) {
                    $comando = substr($comando, strlen("DELIMITER ;;\n"), -strlen(";;\nDELIMITER ;\n"));
                }
                // Uma view pode depender de outra que ainda não existe: ficam para o fim.
                if (preg_match('/^CREATE\b[^`(]*\bVIEW\b/', $comando)) {
                    $visoes[] = $comando;
                } else {
                    $pdo->exec($comando);
                }
                $comando = '';
            }
            if (trim($comando) !== '') {
                throw new BackupException('A cópia do banco está incompleta.');
            }
            while ($visoes) {
                $faltam = [];
                foreach ($visoes as $visao) {
                    try {
                        $pdo->exec($visao);
                    } catch (\PDOException $e) {
                        $faltam[] = $visao;
                    }
                }
                if (count($faltam) === count($visoes)) {
                    throw new BackupException('Não foi possível recriar as views da cópia.');
                }
                $visoes = $faltam;
            }
        } finally {
            gzclose($gz);
        }
    }

    /** @param array<string, array{tipo: string, motor: ?string}> $tabelas */
    private function esvaziar(PDO $pdo, array $tabelas): void
    {
        $pdo->exec('SET SESSION foreign_key_checks = 0');
        // A marca sai por último: se parar no meio, o próximo ensaio ainda reconhece o banco.
        uksort($tabelas, fn ($a, $b) => ($a === self::TABELA_ENSAIO) <=> ($b === self::TABELA_ENSAIO));
        foreach ($tabelas as $tabela => $info) {
            $pdo->exec(($info['tipo'] === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ').$this->nome($tabela));
        }
    }

    /** @return array<string, array{tipo: string, motor: ?string}> */
    private function tabelas(PDO $pdo): array
    {
        $linhas = $this->consultar($pdo, 'SELECT table_name AS nome, table_type AS tipo, engine AS motor
            FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name');

        return array_column(array_map(fn ($l) => ['nome' => $l['nome'], 'dados' => ['tipo' => $l['tipo'], 'motor' => $l['motor']]], $linhas), 'dados', 'nome');
    }

    private function conectarDestino(string $banco): PDO
    {
        // Compara com todas as conexões do sistema, sem diferenciar maiúsculas.
        foreach (array_keys((array) config('database.connections')) as $conexao) {
            $config = $this->configuracao($conexao);
            if (in_array($config['driver'] ?? '', ['mysql', 'mariadb'], true) && strcasecmp((string) $config['database'], $banco) === 0) {
                throw new BackupException("\"{$banco}\" é um banco usado pelo sistema. Restaure em um banco vazio e separado.");
            }
        }

        return $this->conectar($banco);
    }

    private function conectar(?string $banco = null): PDO
    {
        $config = $this->configuracao((string) config('backup.conexao'));
        if (! in_array($config['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new BackupException('O backup do banco só funciona com MySQL ou MariaDB.');
        }
        $config = array_merge($config, [
            'name'    => 'backup',
            'prefix'  => '',
            'strict'  => null,
            'options' => [
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
                PDO::ATTR_EMULATE_PREPARES         => true,
                PDO::ATTR_STRINGIFY_FETCHES        => true,
            ] + ($config['options'] ?? []),
        ], $banco === null ? [] : ['database' => $banco]);

        try {
            return app('db.factory')->make($config, 'backup')->getPdo();
        } catch (\PDOException $e) {
            throw new BackupException('Não foi possível conectar ao banco'.($banco ? " \"{$banco}\"" : '').' para o backup (código '.$e->getCode().').');
        }
    }

    private function configuracao(string $conexao): array
    {
        return (new ConfigurationUrlParser)->parseConfiguration((array) config("database.connections.{$conexao}"));
    }

    private function consultar(PDO $pdo, string $sql): array
    {
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function nome(string $nome): string
    {
        return '`'.str_replace('`', '``', $nome).'`';
    }

    /** O usuário dono da view ou do gatilho pode não existir no servidor da restauração. */
    private function semDono(string $sql): string
    {
        return (string) preg_replace('/\sDEFINER=`(?:[^`]|``)*`@`(?:[^`]|``)*`/', '', $sql, 1);
    }
}
