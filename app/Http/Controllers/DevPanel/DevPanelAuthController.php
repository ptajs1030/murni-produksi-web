<?php

namespace App\Http\Controllers\DevPanel;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DevPanelAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class DevPanelAuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (! config('backup.dev_panel.enabled', false)) {
            abort(404);
        }

        if ($request->session()->get(DevPanelAuth::SESSION_KEY) === true) {
            return redirect()->route('dev-panel.dashboard');
        }

        return view('dev-panel.login', [
            'isConfigured' => $this->isConfigured(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        if (! config('backup.dev_panel.enabled', false)) {
            abort(404);
        }

        if (! $this->isConfigured()) {
            return back()->withErrors([
                'credentials' => 'Layanan belum tersedia. Hubungi administrator sistem.',
            ]);
        }

        $validated = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $expectedUsername = (string) config('backup.dev_panel.username', '');
        $expectedPassword = (string) config('backup.dev_panel.password', '');

        $usernameValid = hash_equals($expectedUsername, $validated['username']);
        $passwordValid = $this->verifyPassword($validated['password'], $expectedPassword);

        if (! ($usernameValid && $passwordValid)) {
            Log::warning('Dev Panel login failed', [
                'ip' => $request->ip(),
                'username' => $validated['username'],
            ]);

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['credentials' => 'Username atau password salah.']);
        }

        // Regenerate session ID untuk mencegah session fixation, tanpa menyentuh auth guard utama
        $request->session()->regenerate();
        $request->session()->put([
            DevPanelAuth::SESSION_KEY => true,
            DevPanelAuth::SESSION_USERNAME_KEY => $expectedUsername,
            DevPanelAuth::SESSION_LOGIN_AT_KEY => now()->toDateTimeString(),
        ]);

        Log::info('Dev Panel login succeeded', [
            'ip' => $request->ip(),
            'username' => $expectedUsername,
        ]);

        return redirect()->route('dev-panel.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        // Hanya hapus session key Dev Panel agar tidak me-logout user aplikasi utama
        $request->session()->forget([
            DevPanelAuth::SESSION_KEY,
            DevPanelAuth::SESSION_USERNAME_KEY,
            DevPanelAuth::SESSION_LOGIN_AT_KEY,
        ]);

        return redirect()->route('dev-panel.login')
            ->with('success', 'Berhasil keluar dari Dev Panel.');
    }

    protected function isConfigured(): bool
    {
        return filled(config('backup.dev_panel.username'))
            && filled(config('backup.dev_panel.password'));
    }

    protected function verifyPassword(string $input, string $expected): bool
    {
        // Dukung hash bcrypt/argon (misal hasil Hash::make()) maupun plain text di .env
        if (str_starts_with($expected, '$2y$') || str_starts_with($expected, '$2a$') || str_starts_with($expected, '$argon2')) {
            return password_verify($input, $expected);
        }

        return hash_equals($expected, $input);
    }
}
