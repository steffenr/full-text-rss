<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use DOMNode;

final readonly class Candidate
{
    public function __construct(
        public DOMNode $node,
        public float $score,
        public int $textLength,
        public float $linkDensity,
    ) {}
}
