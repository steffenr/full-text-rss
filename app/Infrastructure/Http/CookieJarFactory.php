<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use GuzzleHttp\Cookie\CookieJar;

/**
 * One in-memory jar per fetch: cookies set by a redirect hop (consent walls,
 * session bounces) are replayed on the next hop, and nothing outlives the
 * request.
 */
final class CookieJarFactory
{
    public function create(): CookieJar
    {
        return new CookieJar;
    }
}
