<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * What the caller expects the given URL to be: a feed, a plain page, or
 * whatever the response turns out to be.
 */
enum AcceptMode: string
{
    case Auto = 'auto';
    case Html = 'html';
    case Feed = 'feed';

    public static function fromLegacy(?string $value): self
    {
        return match (mb_strtolower(trim((string) $value))) {
            'html' => self::Html,
            'feed' => self::Feed,
            default => self::Auto,
        };
    }
}
