<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use InvalidArgumentException;

/**
 * A legacy config file contains something other than literal option assignments.
 */
final class LegacyConfigError extends InvalidArgumentException
{
    public static function at(int $line, string $problem): self
    {
        return new self(sprintf('Line %d: %s Only `$options->name = <literal>;` statements and comments are allowed.', $line, $problem));
    }
}
