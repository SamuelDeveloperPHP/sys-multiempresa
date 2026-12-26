<?php

namespace Tests\Unit\Erros;

use App\Services\Erros\LimpaTexto;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LimpaTextoTest extends TestCase
{
    #[DataProvider('mensagens')]
    public function test_mensagem(string $entrada, string $esperado): void
    {
        $this->assertSame($esperado, LimpaTexto::mensagem($entrada));
    }

    public static function mensagens(): array
    {
        return [
            'nome de código fica' => ['Undefined array key "veiculo_id"', 'Undefined array key "veiculo_id"'],
            'coluna fica' => ["SQLSTATE[42S22]: Unknown column 'km_final' in 'field list'", "SQLSTATE[42S22]: Unknown column 'km_final' in '…'"],
            'sql com valores sai' => ["Falhou (Connection: mysql, SQL: insert into `f` values ('Maria', 12345678901))", 'Falhou'],
            'valor duplicado sai' => ["Duplicate entry 'maria' for key 'users_email_unique'", "Duplicate entry '…' for key 'users_email_unique'"],
            'cpf, e-mail e placa' => ['CPF 123.456.789-01 de ana.b@exemplo.com.br, placa ABC1D23 e ABC-1234', 'CPF # de [e-mail], placa [placa] e [placa]'],
            'telefone' => ['Ligar para (11) 98765-4321 agora', 'Ligar para (# agora'],
            'segredo' => ['token: abcdef123456 e Bearer eyJhbGciOiJIUzI1NiJ9', 'token: … e Bearer …'],
            'endereço perde parâmetros' => ['Erro em https://a.test/x?cpf=1&t=2 ao abrir', 'Erro em https://a.test/x ao abrir'],
            'texto entre aspas' => ["Funcionário 'Maria da Silva' sem cadastro", "Funcionário '…' sem cadastro"],
            'número curto fica' => ['HTTP 422 na linha 87', 'HTTP 422 na linha 87'],
            'utf-8 quebrado' => ["a\xB1b", 'a?b'],
        ];
    }

    public function test_tela(): void
    {
        $this->assertSame('/mobile/veiculos/#/checklist', LimpaTexto::tela('/mobile/veiculos/123/checklist?cpf=1#x'));
        $this->assertSame('/admin/frota/{veiculo}', LimpaTexto::tela('/admin/frota/{veiculo}'));
        $this->assertSame('/reset-password/#', LimpaTexto::tela('/reset-password/a8f7c6e5d4b3a2918273645546372819'));
        $this->assertSame('/', LimpaTexto::tela('/'));
        $this->assertNull(LimpaTexto::tela(''));
    }

    public function test_pilha_fica_relativa_e_sem_endereco(): void
    {
        $this->assertSame("app/X.php:10 A->b()\nat f (build/assets/Index-ab.js:1:20)", LimpaTexto::pilha([
            base_path('app/X.php').':10 A->b()', 'at f (https://sistema.test/build/assets/Index-ab.js?v=2:1:20)',
        ]));
        $this->assertNull(LimpaTexto::pilha(''));
    }

    public function test_pilha_do_navegador_nao_repete_a_mensagem(): void
    {
        $this->assertSame("at f (build/a.js:1:2)\nat Array.sort (<anonymous>)", LimpaTexto::pilhaDoNavegador(
            "Error: CPF 123.456.789-01\nda Maria\n    at f (https://s.test/build/a.js:1:2)\n    at Array.sort (<anonymous>)"));
        $this->assertSame('f@build/a.js:1:2', LimpaTexto::pilhaDoNavegador("f@https://s.test/build/a.js:1:2\nmaria@exemplo.test"));
        $this->assertNull(LimpaTexto::pilhaDoNavegador('Error: Maria'));
    }
}
