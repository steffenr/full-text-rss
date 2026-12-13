<?php

declare(strict_types=1);

namespace App\Domain\SitePattern;

use DateTimeImmutable;

/**
 * Where a stored pattern comes from: the custom file overrides the standard
 * one directive by directive, so both may exist.
 */
final readonly class PatternInfo
{
    public function __construct(
        public string $host,
        public bool $custom,
        public bool $standard,
        public ?DateTimeImmutable $modified,
    ) {}

    public function source(): string
    {
        return match (true) {
            $this->custom && $this->standard => 'custom + standard',
            $this->custom => 'custom',
            default => 'standard',
        };
    }
}
