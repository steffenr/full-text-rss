<?php

declare(strict_types=1);

namespace App\Domain\Feed;

/**
 * Item attachment, carried through from the source feed and rendered as
 * media:content.
 */
final readonly class Enclosure
{
    public function __construct(
        public string $url,
        public ?string $type = null,
        public ?int $length = null,
    ) {}
}
