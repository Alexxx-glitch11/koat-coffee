<?php

namespace App\Http\Controllers;

use App\Models\Karyawan;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! $this->googleTerkonfigurasi()) {
            return redirect()->route('login')->with(
                'galat',
                __('Login Google belum dikonfigurasi oleh administrator.')
            );
        }

        return Socialite::driver('google')
            ->redirectUrl($this->redirectUri())
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->googleTerkonfigurasi()) {
            return redirect()->route('login')->with(
                'galat',
                __('Login Google belum dikonfigurasi oleh administrator.')
            );
        }

        try {
            $googleUser = Socialite::driver('google')
                ->redirectUrl($this->redirectUri())
                ->user();
        } catch (\Throwable) {
            return redirect()->route('login')->with(
                'galat',
                __('Gagal masuk dengan Google. Silakan coba lagi.')
            );
        }

        $raw = property_exists($googleUser, 'user') && is_array($googleUser->user)
            ? $googleUser->user
            : (method_exists($googleUser, 'getRaw') && is_array($googleUser->getRaw()) ? $googleUser->getRaw() : []);

        if ((array_key_exists('email_verified', $raw) && ! $raw['email_verified'])
            || (array_key_exists('verified_email', $raw) && ! $raw['verified_email'])) {
            return redirect()->route('login')->with(
                'galat',
                __('Email Google belum terverifikasi.')
            );
        }

        $googleId = trim((string) $googleUser->getId());
        $email = mb_strtolower(trim((string) $googleUser->getEmail()));

        if ($googleId === '' || $email === '') {
            return redirect()->route('login')->with(
                'galat',
                __('Akun Google tidak memberikan alamat email yang valid.')
            );
        }

        $karyawan = Karyawan::query()->where('google_id', $googleId)->first();

        if ($karyawan === null) {
            $karyawan = Karyawan::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($karyawan !== null && $karyawan->google_id !== null && $karyawan->google_id !== $googleId) {
                return redirect()->route('login')->with(
                    'galat',
                    __('Akun Google Anda tidak cocok dengan akun yang tertaut. Hubungi Admin atau Manajer.')
                );
            }
        }

        if ($karyawan === null || ! $karyawan->is_active) {
            return redirect()->route('login')->with(
                'galat',
                __('Akun Google Anda belum terdaftar atau tidak aktif. Hubungi Admin atau Manajer.')
            );
        }

        if ($karyawan->google_id === null) {
            $karyawan->forceFill(['google_id' => $googleId])->save();
            AuditService::catat('karyawan.taut_google', $karyawan, null, ['email' => $karyawan->email], $karyawan->id);
        }

        AuditService::catat('auth.login_google', $karyawan, null, ['email' => $karyawan->email], $karyawan->id);

        Auth::login($karyawan, false);
        $request->session()->regenerate();

        return redirect()->intended(route('beranda'));
    }

    private function googleTerkonfigurasi(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    private function redirectUri(): string
    {
        return (string) (config('services.google.redirect') ?: route('auth.google.callback'));
    }
}
