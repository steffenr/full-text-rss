<?php

declare(strict_types=1);

namespace App\Domain\Feed;

/**
 * A complete, renderable feed. Serializers turn this into RSS or JSON; the
 * model itself knows nothing about the wire format.
 */
final readonly class Feed
{
    /**
     * @param  array<int, FeedItem>  $items
     */
    public function __construct(
        public string $title,
        public string $description,
        public ?string $link,
        public ?FeedImage $image,
        public ?int $ttl,
        public string $selfUrl,
        public string $sourceUrl,
        public array $items,
    ) {}
}
