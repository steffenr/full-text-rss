<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use App\Domain\SitePattern\PatternParseError;
use App\Domain\SitePattern\PatternRepository;

final readonly class SavePattern
{
    public function __construct(private PatternRepository $patterns) {}

    /**
     * Writes the custom pattern file for the host in the legacy text format.
     *
     * @throws PatternParseError with line-level errors when the content is invalid
     */
    public function handle(string $host, string $content): void
    {
        $this->patterns->save($host, str_replace("\r\n", "\n", $content));
    }
}
