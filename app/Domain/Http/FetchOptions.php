<?php

declare(strict_types=1);

namespace App\Domain\Http;

final readonly class FetchOptions
{
    /**
     * @param  array<string, string>  $headers  extra request headers, e.g. from a site pattern
     * @param  bool  $raw  return the body bytes as received (no charset decoding), for archives and other binary payloads
     * @param  bool  $enforcePolicy  apply the operator's allow/block lists to every hop (feed and page fetches)
     */
    public function __construct(
        public array $headers = [],
        public ?string $proxy = null,
        public bool $followRedirects = true,
        public ?string $userAgent = null,
        public bool $raw = false,
        public bool $enforcePolicy = false,
    ) {}
}
