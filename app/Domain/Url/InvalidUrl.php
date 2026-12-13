<?php

declare(strict_types=1);

namespace App\Domain\Url;

use RuntimeException;

final class InvalidUrl extends RuntimeException
{
    public static function forInput(string $input): self
    {
        return new self(sprintf('Invalid URL supplied: %s', $input));
    }

    public static function forReason(string $reason): self
    {
        return new self($reason);
    }
}
