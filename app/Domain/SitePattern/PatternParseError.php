<?php

declare(strict_types=1);

namespace App\Domain\SitePattern;

use RuntimeException;

final class PatternParseError extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /**
     * @param  list<string>  $errors
     */
    public static function invalid(string $host, array $errors): self
    {
        return new self(sprintf('Invalid pattern for %s: %s', $host, implode('; ', $errors)), $errors);
    }

    public static function unsafeHost(string $host): self
    {
        return new self(sprintf('Unsafe pattern host name: "%s"', $host));
    }
}
