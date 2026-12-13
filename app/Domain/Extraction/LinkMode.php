<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

/**
 * How links inside extracted content are rewritten.
 */
enum LinkMode: string
{
    case Preserve = 'preserve';
    case Footnotes = 'footnotes';
    case Remove = 'remove';

    public static function fromLegacy(?string $value): ?self
    {
        return self::tryFrom(mb_strtolower(trim((string) $value)));
    }
}
