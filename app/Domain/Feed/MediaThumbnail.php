<?php

declare(strict_types=1);

namespace App\Domain\Feed;

/**
 * Item image, rendered as media:thumbnail. Width and height are advisory and
 * come from the source markup when it exposes them.
 */
final readonly class MediaThumbnail
{
    public function __construct(
        public string $url,
        public ?int $width = null,
        public ?int $height = null,
    ) {}
}
