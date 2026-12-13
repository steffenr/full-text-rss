<?php

declare(strict_types=1);

namespace App\Domain\Feed;

/**
 * A source feed as read from the network, normalised across RSS, Atom and RDF.
 */
final readonly class ParsedFeed
{
    /**
     * @param  list<ParsedFeedItem>  $items
     */
    public function __construct(
        public ?string $title,
        public ?string $description,
        public ?string $link,
        public ?string $imageUrl,
        public ?int $ttl,
        public array $items,
    ) {}
}
