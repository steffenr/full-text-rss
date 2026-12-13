<?php

declare(strict_types=1);

namespace App\Domain\Feed;

/**
 * Channel-level image (the RSS <image> element).
 */
final readonly class FeedImage
{
    public function __construct(
        public string $url,
        public ?string $title = null,
        public ?string $link = null,
    ) {}
}
