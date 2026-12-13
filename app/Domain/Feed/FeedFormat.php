<?php

declare(strict_types=1);

namespace App\Domain\Feed;

enum FeedFormat: string
{
    case Rss = 'rss';
    case Json = 'json';

    /**
     * The legacy endpoint only ever switched to JSON on the literal "json";
     * every other value, including an empty one, produced RSS.
     */
    public static function fromLegacy(?string $value): self
    {
        return mb_strtolower(trim((string) $value)) === 'json' ? self::Json : self::Rss;
    }
}
