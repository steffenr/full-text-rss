<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

use App\Domain\Feed\Feed;

final readonly class GenerateFeedResult
{
    /**
     * @param  list<string>  $debug
     * @param  list<ItemFailure>  $warnings
     * @param  bool  $extractionFailed  true when any item (or the input) yielded no full text
     */
    public function __construct(
        public Feed $feed,
        public array $debug,
        public array $warnings,
        public bool $extractionFailed,
    ) {}
}
