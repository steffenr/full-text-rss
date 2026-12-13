<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

/**
 * Diagnostic output requested by the caller. "1" is the legacy shorthand for
 * plain-text diagnostics.
 */
enum DebugMode: string
{
    case Off = 'off';
    case Text = 'text';
    case RawHtml = 'rawhtml';
    case ParsedHtml = 'parsedhtml';

    public static function fromLegacy(?string $value): self
    {
        return match (mb_strtolower(trim((string) $value))) {
            '1', 'text' => self::Text,
            'rawhtml' => self::RawHtml,
            'parsedhtml' => self::ParsedHtml,
            default => self::Off,
        };
    }
}
