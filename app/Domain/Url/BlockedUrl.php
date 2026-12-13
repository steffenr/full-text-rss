<?php

declare(strict_types=1);

namespace App\Domain\Url;

use RuntimeException;

final class BlockedUrl extends RuntimeException
{
    public static function forHost(string $host, string $reason): self
    {
        return new self(sprintf('Blocked URL host %s: %s', $host, $reason));
    }
}
