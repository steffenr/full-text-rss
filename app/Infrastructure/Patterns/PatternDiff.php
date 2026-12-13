<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

/**
 * Difference between an upstream archive and the standard pattern directory.
 */
final readonly class PatternDiff
{
    /**
     * @param  list<string>  $added  pattern names only in the archive
     * @param  list<string>  $changed  pattern names whose content differs
     * @param  list<string>  $removed  pattern names only in the standard directory
     * @param  array<string, string>  $skipped  archive entry => reason it is not imported
     * @param  array<string, string>  $files  pattern name => content for added and changed entries
     */
    public function __construct(
        public array $added,
        public array $changed,
        public array $removed,
        public array $skipped,
        public string $manifestHash,
        public int $unchanged = 0,
        public array $files = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->added === [] && $this->changed === [] && $this->removed === [];
    }
}
