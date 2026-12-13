<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

final readonly class ExtractionOptions
{
    public function __construct(
        public LinkMode $links,
        public bool $images,
        public bool $xss,
        public ?ParserName $parser = null,
    ) {}
}
