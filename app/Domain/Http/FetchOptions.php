<?php

declare(strict_types=1);

namespace App\Domain\Http;

final readonly class FetchOptions
{
    /**
     * @param  array<string, string>  $headers  extra request headers, e.g. from a site pattern
     */
    public function __construct(
        public array $headers = [],
        public ?string $proxy = null,
        public bool $followRedirects = true,
        public ?string $userAgent = null,
    ) {}
}
