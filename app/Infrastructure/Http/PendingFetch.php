<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Url\Url;
use GuzzleHttp\Cookie\CookieJar;

/**
 * One request in a concurrent batch, with the per-request state the fetcher
 * needs once the pooled response arrives.
 */
final readonly class PendingFetch
{
    public function __construct(
        public int|string $key,
        public Url $url,
        public CookieJar $jar,
        public ResponseLimiter $limiter,
    ) {}
}
