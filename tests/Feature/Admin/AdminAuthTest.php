<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    RateLimiter::clear('admin-login');
    config(['admin.username' => 'admin', 'admin.password_hash' => Hash::make('secret'), 'admin.password' => null]);
});

it('shows the login form and protects admin pages', function (): void {
    $this->get('/admin/login')->assertOk()->assertSee('name="password"', false)->assertSee('name="_token"', false);
    $this->get('/admin')->assertRedirect(route('admin.login'));
    $this->get('/admin/cache')->assertRedirect(route('admin.login'));
});

it('rejects wrong credentials and throttles attempts', function (): void {
    foreach (range(1, 5) as $attempt) {
        $this->post('/admin/login', ['username' => 'admin', 'password' => 'bad'])
            ->assertRedirect()
            ->assertSessionHasErrors('username');
    }

    $this->post('/admin/login', ['username' => 'admin', 'password' => 'bad'])->assertStatus(429);
    $this->post('/admin/login', ['username' => 'admin', 'password' => 'secret'])->assertStatus(429);
});

it('rejects a wrong username', function (): void {
    $this->post('/admin/login', ['username' => 'root', 'password' => 'secret'])->assertSessionHasErrors('username');
    $this->get('/admin')->assertRedirect(route('admin.login'));
});

it('logs in, regenerates the session and logs out', function (): void {
    $this->post('/admin/login', ['username' => 'admin', 'password' => 'secret'])->assertRedirect('/admin');
    $this->get('/admin')->assertOk();

    $this->post('/admin/logout')->assertRedirect(route('admin.login'));
    $this->get('/admin')->assertRedirect(route('admin.login'));
});

it('accepts the plaintext fallback with a warning', function (): void {
    Log::spy();
    config(['admin.password_hash' => null, 'admin.password' => 'plain-secret']);

    $this->post('/admin/login', ['username' => 'admin', 'password' => 'plain-secret'])->assertRedirect('/admin');

    Log::shouldHaveReceived('warning')->once();
});

it('refuses every login when no password is configured', function (): void {
    config(['admin.password_hash' => null, 'admin.password' => null]);

    $this->post('/admin/login', ['username' => 'admin', 'password' => ''])->assertSessionHasErrors('username');
    $this->get('/admin/login')->assertSee('not configured');
});
