<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Access-Control-Allow-Origin: *` on the public endpoints when CORS is enabled.
 */
final class AddCorsHeader
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config()->boolean('fulltext.cors')) {
            $response->headers->set('Access-Control-Allow-Origin', '*');
        }

        return $response;
    }
}
