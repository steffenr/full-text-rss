<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

/**
 * Which HTML parser to use. The HTML5 parser handles broken markup far more
 * forgivingly, so it is the default; the libxml path stays available because
 * some site patterns were written against its XPath behaviour.
 */
enum ParserName: string
{
    case Libxml = 'libxml';
    case Html5Php = 'html5php';

    public static function fromLegacy(?string $value): ?self
    {
        return self::tryFrom(mb_strtolower(trim((string) $value)));
    }
}
