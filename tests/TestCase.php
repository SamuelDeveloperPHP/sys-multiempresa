<?php

namespace Tests;

use App\Models\User;
use App\Support\TwoFactorAuthentication;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;

abstract class TestCase extends BaseTestCase
{
    /**
     * Os testes de PHP não dependem de npm run build: sem isto, toda tela
     * responde 500 quando public/build não existe. O build tem tarefa própria no CI.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * actingAs representa uma sessão completamente autenticada nos testes.
     * Cenários que exercitam o desafio 2FA devem entrar pelo POST /login.
     */
    public function actingAs(UserContract $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        if ($user instanceof User) {
            $this->withSession([
                TwoFactorAuthentication::SESSION_USER_KEY => $user->id,
                TwoFactorAuthentication::SESSION_TIME_KEY => now()->toIso8601String(),
                TwoFactorAuthentication::SESSION_TEST_COMPLETE_KEY => true,
            ]);
        }

        return $this;
    }
}
