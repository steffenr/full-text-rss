<?php

declare(strict_types=1);

use App\Http\Middleware\AddCorsHeader;
use App\Http\Middleware\AddRobotsHeader;
use App\Http\Middleware\StartSessionForDebug;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::middleware([EncryptCookies::class, StartSessionForDebug::class, SubstituteBindings::class, AddRobotsHeader::class, AddCorsHeader::class])->group(base_path('routes/legacy.php'));
            Route::middleware(['web', AddRobotsHeader::class])->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy the client IP, scheme and host come from its X-Forwarded-* headers.
        // FTR_TRUSTED_PROXIES: comma-separated proxy IPs/CIDRs, or `*` when only the proxy can reach the app.
        $trusted = trim((string) env('FTR_TRUSTED_PROXIES', ''));

        if ($trusted !== '') {
            $middleware->trustProxies(at: $trusted === '*' ? '*' : array_map(trim(...), explode(',', $trusted)));
        }

        // Written by the theme toggle in the browser, so it cannot be encrypted.
        $middleware->encryptCookies(except: ['theme']);

        $middleware->validateCsrfTokens(except: [
            'makefulltextfeed.php',
            'feed',
            'extract.php',
            'extract',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
