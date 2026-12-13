<?php

declare(strict_types=1);

namespace App\Domain\Feed;

use DateTimeImmutable;

/**
 * One feed entry after extraction. Every optional value is genuinely
 * optional: a failed item still becomes an entry carrying the error message.
 */
final readonly class FeedItem
{
    /**
     * @param  array<int, string>  $categories
     * @param  array<int, Enclosure>  $enclosures
     * @param  array<string, ?string>  $openGraph  og_* values of the page (simple JSON only)
     * @param  array<string, ?string>  $twitterCard  twitter_* values of the page (simple JSON only)
     */
    public function __construct(
        public string $title,
        public string $link,
        public string $content,
        public ?string $excerpt,
        public ?string $author,
        public ?DateTimeImmutable $date,
        public ?string $effectiveUrl,
        public ?string $language,
        public ?string $type,
        public array $categories,
        public array $enclosures,
        public ?string $guid,
        public ?MediaThumbnail $thumbnail = null,
        public array $openGraph = [],
        public array $twitterCard = [],
    ) {}
}
