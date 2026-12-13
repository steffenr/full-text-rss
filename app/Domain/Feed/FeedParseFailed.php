<?php

declare(strict_types=1);

namespace App\Domain\Feed;

use RuntimeException;
use Throwable;

final class FeedParseFailed extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self(sprintf('Unable to parse feed: %s', $reason), 0, $previous);
    }
}
