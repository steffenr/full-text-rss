<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin pages require the admin session flag set by a successful login.
 */
final class EnsureAdmin
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(config()->string('admin.session_key')) !== true) {
            return redirect()->guest(route('admin.login'));
        }

        return $next($request);
    }
}
