<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use DateTimeImmutable;

final readonly class ExtractionResult
{
    /**
     * @param  array<string, ?string>  $openGraph
     * @param  array<string, ?string>  $twitterCard
     * @param  list<string>  $debug  human-readable trace of pipeline decisions
     */
    public function __construct(
        public bool $success,
        public string $title,
        public string $bodyHtml,
        public ?string $author,
        public ?DateTimeImmutable $date,
        public ?string $language,
        public ?string $canonicalUrl,
        public array $openGraph,
        public array $twitterCard,
        public bool $nativeAd,
        public int $wordCount,
        public ?string $nextPageUrl,
        public array $debug,
        public ?string $singlePageUrl = null,
    ) {}
}
