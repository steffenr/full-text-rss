<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

/**
 * Why one URL (the input or an item page) produced no full text.
 */
final readonly class ItemFailure
{
    public function __construct(
        public string $url,
        public string $reason,
    ) {}

    public function describe(): string
    {
        return sprintf('%s: %s', $this->url, $this->reason);
    }
}
