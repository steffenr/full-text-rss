<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use DateTimeImmutable;
use DOMNode;

final readonly class PatternResult
{
    /**
     * @param  list<string>  $debug
     */
    public function __construct(
        public ?string $title = null,
        public ?DOMNode $body = null,
        public ?string $author = null,
        public ?DateTimeImmutable $date = null,
        public ?string $nextPageUrl = null,
        public ?string $singlePageUrl = null,
        public array $debug = [],
    ) {}
}
