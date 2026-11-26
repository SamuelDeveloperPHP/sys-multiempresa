<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class LoginRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user, Company $company): void
    {
        DB::table('company_user')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_verified_user_goes_straight_to_dashboard_without_company_selection(): void
    {
        $google2fa = new Google2FA();
        $secret = $google2fa->generateSecretKey();
        $user = User::factory()->create([
            'type' => 'manager',
            'google2fa_enabled' => true,
            'google2fa_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ]);
        $company = Company::create(['name' => 'Alpha', 'slug' => 'alpha']);
        $this->link($user, $company);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.verify'), ['code' => $google2fa->getCurrentOtp($secret)])
            ->assertRedirect('/dashboard');

        $response = $this->get('/dashboard');
        $this->assertNotSame(route('companies.select'), $response->headers->get('Location'));
        $this->assertSame($company->id, session('current_company_id'));
    }

    public function test_first_linked_company_by_name_is_selected(): void
    {
        $user = User::factory()->create(['type' => 'user']);
        $this->link($user, Company::create(['name' => 'Zeta', 'slug' => 'zeta']));
        $this->link($user, $alpha = Company::create(['name' => 'Alpha', 'slug' => 'alpha']));

        $this->actingAs($user)->get('/dashboard');

        $this->assertSame($alpha->id, session('current_company_id'));
    }

    public function test_user_without_company_still_sees_the_selection_page(): void
    {
        $user = User::factory()->create(['type' => 'user']);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('companies.select'));
    }

    public function test_user_without_two_factor_is_still_sent_to_profile(): void
    {
        $user = User::factory()->create(['type' => 'manager']);
        $this->link($user, Company::create(['name' => 'Alpha', 'slug' => 'alpha']));

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('profile.edit'));
    }

    public function test_first_activation_sends_user_to_dashboard_with_recovery_codes(): void
    {
        $user = User::factory()->create(['type' => 'manager']);
        $this->link($user, Company::create(['name' => 'Alpha', 'slug' => 'alpha']));

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('profile.edit'));
        $this->post(route('profile.2fa.generate'));
        $secret = session('google2fa_secret');

        $this->post(route('profile.2fa.enable'), ['code' => (new Google2FA())->getCurrentOtp($secret)])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('two_factor_recovery_codes');
    }
}
