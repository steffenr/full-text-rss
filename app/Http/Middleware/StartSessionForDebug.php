<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public endpoints run without sessions, so their cacheable responses
 * never carry session or CSRF cookies. Only a `debug` request that already
 * brings a session cookie gets its session loaded, which is what
 * `fulltext.debug = admin` needs to recognise a logged-in admin.
 */
final readonly class StartSessionForDebug
{
    public function __construct(private StartSession $sessions) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query->has('debug') && $request->cookies->has(config()->string('session.cookie'))) {
            /** @var Response $response StartSession returns what $next returns */
            $response = $this->sessions->handle($request, $next);

            return $response;
        }

        return $next($request);
    }
}
