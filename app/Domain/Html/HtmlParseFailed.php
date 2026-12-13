<?php

declare(strict_types=1);

namespace App\Domain\Html;

use RuntimeException;
use Throwable;

final class HtmlParseFailed extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self(sprintf('Unable to parse HTML: %s', $reason), 0, $previous);
    }
}
