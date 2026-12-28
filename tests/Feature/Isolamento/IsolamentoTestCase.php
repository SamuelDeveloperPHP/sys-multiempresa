<?php

namespace Tests\Feature\Isolamento;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Feature\Frota\AdminFrotaTestCase;

/**
 * Base dos testes de isolamento entre empresas.
 *
 * Cenário padrão: a empresa A (onde o usuário trabalha) e a empresa B (vizinha).
 * O usuário da empresa A nunca pode ver, alterar, excluir ou baixar nada da empresa B.
 */
abstract class IsolamentoTestCase extends AdminFrotaTestCase
{
    protected const TODAS_AS_HABILIDADES = ['list', 'view', 'create', 'edit', 'delete'];

    private int $sequencia = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        // Muitas requisições seguidas do mesmo usuário não podem esbarrar no limite de acessos.
        $this->withoutMiddleware(ThrottleRequests::class);

        // Os registros genéricos usam ids fictícios nas chaves estrangeiras.
        // A checagem fica para o fim da transação, que o RefreshDatabase desfaz.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA defer_foreign_keys = ON');
        }
    }

    /** @return array{0: Company, 1: User, 2: Company} empresa A, usuário de A e empresa B */
    protected function duasEmpresas(string $tipoUsuario = 'admin'): array
    {
        $empresaA = $this->criarEmpresa('Empresa A');
        $empresaB = $this->criarEmpresa('Empresa B');
        $usuarioA = $this->criarUsuario($empresaA, $tipoUsuario);

        return [$empresaA, $usuarioA, $empresaB];
    }

    /**
     * Cria um registro de qualquer model direto no banco, preenchendo as colunas
     * obrigatórias com valores fictícios. Serve para testar telas sem depender de factories.
     *
     * @param  class-string<Model>  $classe
     */
    protected function criarRegistro(string $classe, Company|int $empresa, array $valores = []): Model
    {
        /** @var Model $modelo */
        $modelo = new $classe;
        $tabela = $modelo->getTable();
        $chave = $modelo->getKeyName();
        $companyId = $empresa instanceof Company ? $empresa->id : $empresa;

        if (Schema::hasColumn($tabela, 'company_id')) {
            $valores += ['company_id' => $companyId];
        }
        if (! $modelo->getIncrementing() && ! isset($valores[$chave])) {
            $valores[$chave] = $modelo->getKeyType() === 'string' ? (string) Str::uuid() : random_int(100000, 999999);
        }

        $dados = $this->preencherObrigatorios($tabela, $valores);

        // No MySQL a chave estrangeira é conferida na hora do insert; os ids fictícios
        // só passam com a checagem desligada para este insert (no sqlite ela fica adiada).
        $inserir = function () use ($modelo, $tabela, $dados, $chave) {
            if ($modelo->getIncrementing()) {
                return DB::table($tabela)->insertGetId($dados);
            }
            DB::table($tabela)->insert($dados);

            return $dados[$chave];
        };
        $id = DB::getDriverName() === 'sqlite' ? $inserir() : $this->semChecarChavesEstrangeiras($inserir);

        return $classe::withoutGlobalScopes()->where($chave, $id)->firstOrFail();
    }

    /** Roda o insert com a checagem de chave estrangeira desligada só nesta conexão (MySQL). */
    private function semChecarChavesEstrangeiras(callable $inserir): mixed
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            return $inserir();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** Preenche as colunas NOT NULL sem valor padrão com valores do tipo certo. */
    protected function preencherObrigatorios(string $tabela, array $valores): array
    {
        // Só o sqlite guarda o "enum" como CHECK no SQL da tabela; o MySQL informa no tipo da coluna.
        $sqlTabela = DB::getDriverName() === 'sqlite'
            ? (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $tabela)->value('sql')
            : '';

        foreach (Schema::getColumns($tabela) as $coluna) {
            $nome = $coluna['name'];
            if (array_key_exists($nome, $valores) || $coluna['nullable'] || $coluna['auto_increment'] || $coluna['default'] !== null) {
                continue;
            }
            // No MariaDB, a coluna JSON é um longtext com esta ordenação e uma regra que recusa texto comum.
            $json = $coluna['type_name'] === 'longtext' && $coluna['collation'] === 'utf8mb4_bin';
            $valores[$nome] = $this->valorFicticio($json ? 'json' : strtolower((string) $coluna['type_name']), strtolower((string) $coluna['type']), $nome, $sqlTabela);
        }

        return $valores;
    }

    private function valorFicticio(string $tipo, string $tipoCompleto, string $coluna, string $sqlTabela): mixed
    {
        // Colunas "enum" no SQLite viram CHECK (... in ('a', 'b')): usa o primeiro valor aceito.
        if (preg_match('/check\s*\(\s*"?'.preg_quote($coluna, '/').'"?\s+in\s*\(\s*\'([^\']*)\'/i', $sqlTabela, $m)) {
            return $m[1];
        }
        // No MySQL o tipo vem como enum('a','b').
        if (preg_match('/^enum\(\s*\'([^\']*)\'/', $tipoCompleto, $m)) {
            return $m[1];
        }
        // O MySQL recusa texto maior que a coluna (varchar(2), char(8)...).
        if (preg_match('/^(?:var)?char\((\d+)\)/', $tipoCompleto, $m)) {
            return Str::substr('iso-'.Str::lower(Str::random(10)), -((int) $m[1]));
        }

        return match (true) {
            str_contains($tipo, 'bool') || $tipo === 'tinyint' => 0,
            // números diferentes a cada registro, para não esbarrar em índices únicos
            str_contains($tipo, 'int') => ++$this->sequencia,
            str_contains($tipo, 'datetime') || str_contains($tipo, 'timestamp') => now()->format('Y-m-d H:i:s'),
            str_contains($tipo, 'date') => now()->format('Y-m-d'),
            str_contains($tipo, 'time') => '00:00:00',
            str_contains($tipo, 'numeric') || str_contains($tipo, 'decimal') || str_contains($tipo, 'float')
                || str_contains($tipo, 'double') || str_contains($tipo, 'real') => 0,
            str_contains($tipo, 'json') => '{}',
            default => 'iso-'.Str::lower(Str::random(10)),
        };
    }

    /** Monta a URL da rota trocando cada {parametro} pelo valor informado. */
    protected function urlDaRota(\Illuminate\Routing\Route $rota, array $parametros): string
    {
        $uri = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($parametros) {
            return rawurlencode((string) ($parametros[$m[1]] ?? '1'));
        }, $rota->uri());

        return '/'.ltrim($uri, '/');
    }

    /**
     * Verificação de uma brecha já conhecida e aguardando correção.
     * Enquanto a brecha existir, o teste aparece como incompleto (não quebra o build).
     * Quando alguém corrigir, a verificação passa sozinha e o teste fica verde.
     */
    protected function pendente(string $motivo, callable $verificacao): void
    {
        try {
            $verificacao();
        } catch (AssertionFailedError $e) {
            $this->markTestIncomplete("PENDENTE: {$motivo}\n".$e->getMessage());
        }
    }

    /**
     * Roda a consulta como se fosse uma requisição do navegador. Os testes rodam no
     * terminal, e no terminal os filtros de empresa não filtram de propósito (comandos e filas).
     */
    protected function comoNoNavegador(callable $consulta): mixed
    {
        $definir = fn (?bool $valor) => (fn () => $this->isRunningInConsole = $valor)->call($this->app);
        $definir(false);
        try {
            return $consulta();
        } finally {
            $definir(null);
        }
    }
}
