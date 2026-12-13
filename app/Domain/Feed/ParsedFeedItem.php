<?php

declare(strict_types=1);

namespace App\Domain\Feed;

use DateTimeImmutable;

/**
 * One source-feed entry. The permalink is always an absolute http(s) URL;
 * entries without one never reach this type.
 */
final readonly class ParsedFeedItem
{
    /**
     * @param  list<string>  $categories
     * @param  list<Enclosure>  $enclosures
     */
    public function __construct(
        public ?string $title,
        public ?string $permalink,
        public ?string $description,
        public ?string $content,
        public ?string $author,
        public ?DateTimeImmutable $date,
        public array $categories,
        public array $enclosures,
    ) {}
}
