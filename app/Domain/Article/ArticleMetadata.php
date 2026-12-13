<?php

declare(strict_types=1);

namespace App\Domain\Article;

use DateTimeImmutable;

/**
 * What a page says about itself. Missing values are null, never ''.
 */
final readonly class ArticleMetadata
{
    /**
     * @param  array<string, ?string>  $openGraph  og_* keys, all present
     * @param  array<string, ?string>  $twitterCard  twitter_* keys, all present
     */
    public function __construct(
        public ?string $title,
        public ?string $author,
        public ?DateTimeImmutable $date,
        public ?string $language,
        public ?string $canonicalUrl,
        public array $openGraph,
        public array $twitterCard,
    ) {}
}
