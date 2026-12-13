<?php

declare(strict_types=1);

namespace App\Domain\Http;

/**
 * Why a URL could not be fetched. A value, not an exception: one failed item
 * must never abort a feed.
 *
 * Reasons: blocked, invalid_url, network, timeout, http_error, too_large,
 * too_many_redirects.
 */
final readonly class FetchFailure
{
    public function __construct(
        public string $reason,
        public string $message = '',
        public ?int $status = null,
    ) {}
}
