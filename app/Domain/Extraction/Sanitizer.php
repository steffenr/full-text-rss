<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

interface Sanitizer
{
    /**
     * Reduce article HTML to a safe allowlist (no scripts, handlers or frames).
     */
    public function sanitize(string $html): string;
}
