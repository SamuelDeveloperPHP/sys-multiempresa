<?php

namespace Tests\Homologacao;

use App\Services\Backup\BackupException;
use App\Services\Backup\BancoBackup;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/** Copia um banco MySQL de verdade e o restaura em outro, sem usar a base dos demais testes. */
class BackupMySqlTest extends TestCase
{
    private PDO $pdo;
    private string $arquivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $config = DB::connection()->getConfig();
        $this->pdo = new PDO("mysql:host={$config['host']};port={$config['port']};charset=utf8mb4", $config['username'], $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->apagarBancos();
        $this->pdo->exec('CREATE DATABASE backup_origem CHARACTER SET utf8mb4');
        $this->pdo->exec('CREATE DATABASE backup_destino CHARACTER SET utf8mb4');
        config(['database.connections.backup_origem' => ['url' => null, 'database' => 'backup_origem'] + config('database.connections.mysql'),
            'backup.conexao' => 'backup_origem']);
        // A conexão padrão do executor usa DB_URL, que traz o nome do banco dentro.
        config(['database.connections.backup_origem.host' => $config['host'], 'database.connections.backup_origem.port' => $config['port'],
            'database.connections.backup_origem.username' => $config['username'], 'database.connections.backup_origem.password' => $config['password']]);
        $this->arquivo = tempnam(sys_get_temp_dir(), 'bkp');
    }

    protected function tearDown(): void
    {
        $this->apagarBancos();
        @unlink($this->arquivo);
        parent::tearDown();
    }

    public function test_dados_views_e_gatilhos_voltam_iguais(): void
    {
        $this->montarOrigem();
        $banco = app(BancoBackup::class);
        $copia = $banco->copiar($this->arquivo);

        $this->assertSame(3, $copia['tabelas']['a_filha']['linhas']);
        $this->assertStringContainsString('MyISAM', implode(' ', $copia['avisos']));

        $banco->restaurar($this->arquivo, 'backup_destino');
        foreach (['SELECT * FROM pai ORDER BY id', 'SELECT id, pai_id, texto, HEX(bin), b+0, doc, preco, d, zero, ts, ST_AsText(ponto), tipo, dobro FROM a_filha ORDER BY id',
            'SELECT * FROM `nome``estranho`', 'SELECT * FROM a_usa_z ORDER BY id'] as $sql) {
            $this->assertSame($this->ler('backup_origem', $sql), $this->ler('backup_destino', $sql), $sql);
        }
        // Gatilho e contador continuam funcionando no banco restaurado.
        $this->pdo->exec("USE backup_destino");
        $this->pdo->exec("INSERT INTO pai (nome) VALUES ('novo')");
        $this->assertSame([['8', 'NOVO;']], $this->ler('backup_destino', 'SELECT id, nome FROM pai ORDER BY id DESC LIMIT 1'));
    }

    public function test_ensaio_compara_e_esvazia_o_banco(): void
    {
        $this->montarOrigem();
        $banco = app(BancoBackup::class);
        $tabelas = $banco->copiar($this->arquivo)['tabelas'];

        $banco->ensaiar($this->arquivo, 'backup_destino', $tabelas);
        $this->assertSame([], $this->ler('backup_destino', 'SHOW TABLES'));

        $tabelas['pai']['hash'] = str_repeat('0', 64);
        try {
            $banco->ensaiar($this->arquivo, 'backup_destino', $tabelas);
            $this->fail('Deveria perceber a diferença.');
        } catch (BackupException $e) {
            $this->assertStringContainsString('"pai"', $e->getMessage());
        }
        $this->assertSame([], $this->ler('backup_destino', 'SHOW TABLES'));
    }

    public function test_nunca_escreve_em_banco_em_uso_ou_com_dados(): void
    {
        $this->montarOrigem();
        $banco = app(BancoBackup::class);
        $banco->copiar($this->arquivo);
        $this->pdo->exec('CREATE TABLE backup_destino.alheia (id INT)');

        foreach (['backup_origem', 'BACKUP_ORIGEM', DB::connection()->getDatabaseName(), 'backup_destino'] as $destino) {
            foreach ([fn () => $banco->restaurar($this->arquivo, $destino), fn () => $banco->ensaiar($this->arquivo, $destino, [])] as $acao) {
                try {
                    $acao();
                    $this->fail("Escreveu em {$destino}.");
                } catch (BackupException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->assertSame([['alheia']], $this->ler('backup_destino', 'SHOW TABLES'));
    }

    private function montarOrigem(): void
    {
        $this->pdo->exec('USE backup_origem');
        $this->pdo->exec("SET SESSION sql_mode = ''");
        $this->pdo->exec("CREATE TABLE pai (id INT AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(100) COMMENT 'com ; e quebra')");
        $this->pdo->exec("INSERT INTO pai VALUES (5, 'João; -- @@FIM@@'), (7, '🚚 \\\\ '' \\\"')");
        // Vem antes de "pai" na ordem alfabética, mesmo dependendo dela.
        $this->pdo->exec("CREATE TABLE a_filha (id INT PRIMARY KEY, pai_id INT NOT NULL, texto LONGTEXT, bin BLOB, b BIT(4), doc JSON,
            preco DECIMAL(20,6), d DOUBLE, zero DATETIME NULL, ts TIMESTAMP NULL, ponto POINT NULL, tipo ENUM('á','b') NULL,
            dobro INT GENERATED ALWAYS AS (pai_id * 2) STORED, FOREIGN KEY (pai_id) REFERENCES pai(id))");
        $inserir = $this->pdo->prepare('INSERT INTO a_filha (id, pai_id, texto, bin, b, doc, preco, d, zero, ts, ponto, tipo)
            VALUES (?, 5, ?, ?, b\'1010\', ?, ?, ?, ?, ?, ST_GeomFromText(\'POINT(1.5 -2)\'), ?)');
        $inserir->execute([1, "linha\n-- @@FIM@@\nfim\r\n\0", random_bytes(300), '{"a": "ç\"\\\\n", "b": [1, 2.50]}', '12345678901234.123456', 0.1, '0000-00-00 00:00:00', '2026-10-18 03:30:00', 'á']);
        $inserir->execute([2, str_repeat('á', 400000), '', '[]', '-0.000001', 1.7976931348623157e300, null, null, null]);
        $this->pdo->exec('INSERT INTO a_filha (id, pai_id) VALUES (0, 7)');
        $this->pdo->exec('CREATE TABLE `nome``estranho` (`select` INT) ENGINE=MyISAM');
        $this->pdo->exec('INSERT INTO `nome``estranho` VALUES (1), (1), (NULL)');
        $this->pdo->exec('CREATE VIEW z_base AS SELECT id, nome FROM pai');
        $this->pdo->exec('CREATE VIEW a_usa_z AS SELECT id FROM z_base');
        $this->pdo->exec("CREATE TRIGGER pai_bi BEFORE INSERT ON pai FOR EACH ROW BEGIN\n SET NEW.nome = CONCAT(UPPER(NEW.nome), ';');\nEND");
    }

    private function ler(string $banco, string $sql): array
    {
        $this->pdo->exec("USE {$banco}");

        return array_map(fn ($l) => array_map(fn ($v) => $v === null ? null : (string) $v, $l), $this->pdo->query($sql)->fetchAll(PDO::FETCH_NUM));
    }

    private function apagarBancos(): void
    {
        $this->pdo->exec('DROP DATABASE IF EXISTS backup_origem');
        $this->pdo->exec('DROP DATABASE IF EXISTS backup_destino');
    }
}
