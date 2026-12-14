<?php

declare(strict_types=1);

namespace App\Infrastructure\Feed;

use XMLWriter;

/**
 * An XMLWriter that drops the characters XML 1.0 forbids from everything it writes.
 *
 * C0 controls (other than tab, LF, CR) and U+FFFE/U+FFFF carry no meaning in feed
 * text, and a single one makes readers reject the whole feed. What libxml does with
 * them differs by build: some pass them through, others write U+FFFD in their place.
 * Removing them before they reach libxml gives the same feed everywhere.
 */
final class SanitizingXmlWriter extends XMLWriter
{
    public function writeElement(string $name, ?string $content = null): bool
    {
        return parent::writeElement($name, $content === null ? null : self::clean($content));
    }

    public function writeAttribute(string $name, string $value): bool
    {
        return parent::writeAttribute($name, self::clean($value));
    }

    public function text(string $content): bool
    {
        return parent::text(self::clean($content));
    }

    public static function clean(string $text): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $text) ?? $text;
    }
}
