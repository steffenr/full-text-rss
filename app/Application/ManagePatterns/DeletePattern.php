<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use App\Domain\SitePattern\PatternRepository;

final readonly class DeletePattern
{
    public function __construct(private PatternRepository $patterns) {}

    /**
     * Removes the custom file only; an imported standard pattern stays.
     */
    public function handle(string $host): void
    {
        $this->patterns->delete($host);
    }
}
