<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use App\Support\TwoFactorAuthentication;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request)
    {
        return \Inertia\Inertia::render('Admin/Profile/Edit', [
            'user' => array_merge($request->user()->toArray(), [
                'profile_photo_url' => $request->user()->profile_photo_url,
            ]),
            'status' => session('status'),
            'requires_2fa_setup' => !empty(session('google2fa_secret')),
            'two_factor_secret' => session('google2fa_secret'),
            'two_factor_qr_url' => session('google2fa_qr_url'),
            'two_factor_recovery_codes' => session('two_factor_recovery_codes'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'max:2048'],
        ]);

        $user = $request->user();

        if ($user->profile_photo_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($user->profile_photo_path);
        }

        $path = $request->file('photo')->store('profile-photos', 'public');
        
        $user->forceFill([
            'profile_photo_path' => $path,
        ])->save();

        return Redirect::route('profile.edit')->with('message', 'Foto de perfil atualizada!');
    }

    public function updateLocation(Request $request): RedirectResponse
    {
        $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
        ]);

        $request->user()->forceFill([
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
        ])->save();

        return Redirect::route('profile.edit')->with('message', 'Localização atualizada com sucesso!');
    }

    public function generate2faSecret(Request $request): RedirectResponse
    {
        $google2fa = new \PragmaRX\Google2FA\Google2FA();
        $secret = $google2fa->generateSecretKey();
        
        $qrCodeUrl = $google2fa->getQRCodeUrl(
            config('app.name'),
            $request->user()->email,
            $secret
        );

        // Armazenar temporariamente na sessão para o setup
        session([
            'google2fa_secret' => $secret,
            'google2fa_qr_url' => $qrCodeUrl
        ]);

        return Redirect::route('profile.edit')->with('message', 'Escaneie o QR Code para ativar o 2FA.');
    }

    public function enable2fa(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $secret = session('google2fa_secret');

        if (!$secret) {
            return Redirect::route('profile.edit')->withErrors(['code' => 'Nenhum segredo pendente. Gere o QR code novamente.']);
        }

        $google2fa = new \PragmaRX\Google2FA\Google2FA();

        if ($google2fa->verifyKey($secret, $request->code)) {
            $recoveryCodes = collect(range(1, 8))
                ->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))
                ->values();

            $request->user()->forceFill([
                'google2fa_secret' => $secret,
                'google2fa_enabled' => true,
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => $recoveryCodes
                    ->map(fn (string $code) => Hash::make(str_replace('-', '', $code)))
                    ->all(),
            ])->save();

            session()->forget(['google2fa_secret', 'google2fa_qr_url']);
            session()->flash('two_factor_recovery_codes', $recoveryCodes->all());
            TwoFactorAuthentication::markVerified($request, $request->user());
            log_activity('two_factor_enabled', [
                'module' => 'user-security',
                'model_type' => $request->user()::class,
                'model_id' => $request->user()->id,
                'after' => ['enabled' => true, 'recovery_codes' => $recoveryCodes->count()],
            ]);
            
            // Ativação concluída: segue para o destino pendente do login (dashboard
            // por padrão). Os códigos de recuperação vão no flash e são exibidos
            // pelo layout autenticado na página de destino.
            $fallback = $request->user()->type === 'motorista' ? '/mobile/veiculos' : route('dashboard');

            return Redirect::to(session()->pull('auth.two_factor_intended', $fallback))
                ->with('message', 'Autenticação em 2 fatores habilitada!');
        }

        return Redirect::back()->withErrors(['code' => 'O código informado é inválido. Tente novamente.']);
    }

    public function disable2fa(Request $request): RedirectResponse
    {
        if (! TwoFactorAuthentication::enabled($request->user())) {
            session()->forget(['google2fa_secret', 'google2fa_qr_url']);

            return Redirect::route('profile.edit')->with('message', 'Configuração cancelada.');
        }

        if (TwoFactorAuthentication::required($request->user())) {
            return Redirect::route('profile.edit')->withErrors([
                'password' => 'O 2FA é obrigatório para o seu perfil e não pode ser desativado.',
            ]);
        }

        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $request->user()->forceFill([
            'google2fa_secret' => null,
            'google2fa_enabled' => false,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        TwoFactorAuthentication::forget($request);
        log_activity('two_factor_disabled', [
            'module' => 'user-security',
            'model_type' => $request->user()::class,
            'model_id' => $request->user()->id,
            'before' => ['enabled' => true],
            'after' => ['enabled' => false],
        ]);

        return Redirect::route('profile.edit')->with('message', 'Autenticação em 2 fatores desativada.');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
