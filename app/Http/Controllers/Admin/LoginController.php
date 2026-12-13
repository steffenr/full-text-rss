<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Single-account admin login against configured credentials: a password hash
 * (preferred) or a plaintext fallback, throttled per IP and username.
 */
final class LoginController extends Controller
{
    public function show(): View
    {
        return view('admin.login', ['configured' => $this->configured()]);
    }

    public function login(Request $request): Response
    {
        $username = $request->input('username');
        $password = $request->input('password');
        $username = is_string($username) ? trim($username) : '';
        $password = is_string($password) ? $password : '';
        $throttleKey = 'admin-login:'.sha1($request->ip().'|'.mb_strtolower($username));

        if (RateLimiter::tooManyAttempts($throttleKey, config()->integer('admin.throttle.attempts', 5))) {
            return response('Too many login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.', 429, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        if (! $this->valid($username, $password)) {
            RateLimiter::hit($throttleKey, config()->integer('admin.throttle.decay_seconds', 60));

            return back()->withInput($request->only('username'))->withErrors(['username' => 'These credentials do not match.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put(config()->string('admin.session_key'), true);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function valid(string $username, string $password): bool
    {
        $usernameMatches = hash_equals(config()->string('admin.username', 'admin'), $username);
        $hash = config('admin.password_hash');
        $plain = config('admin.password');

        if (is_string($hash) && $hash !== '') {
            return Hash::check($password, $hash) && $usernameMatches;
        }

        if (is_string($plain) && $plain !== '') {
            Log::warning('Admin login uses the plaintext FTR_ADMIN_PASSWORD; set FTR_ADMIN_PASSWORD_HASH instead.');

            return hash_equals($plain, $password) && $usernameMatches;
        }

        return false;
    }

    private function configured(): bool
    {
        return array_any(['admin.password_hash', 'admin.password'], static fn (string $key): bool => is_string(config($key)) && config($key) !== '');
    }
}
