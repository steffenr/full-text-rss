<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

use App\Domain\Extraction\ExtractionOptions;

/**
 * Effective per-request behaviour after forced config and request values
 * have been combined.
 */
final readonly class FeedPolicy
{
    public function __construct(
        public bool $content,
        public bool $summary,
        public int $language,
        public bool $xss,
        public bool $excludeOnFail,
        public bool $effectiveUrl,
        public bool $extractedTitle,
        public ExtractionOptions $options,
    ) {}
}
