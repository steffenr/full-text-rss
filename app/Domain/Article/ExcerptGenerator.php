<?php

declare(strict_types=1);

namespace App\Domain\Article;

/**
 * Plain-text summary of article HTML: the first N words, with "…" appended
 * directly to the last word when the text was cut.
 */
final class ExcerptGenerator
{
    private const string BLOCK_BOUNDARY = '/<\/?(?:p|div|br|hr|li|ul|ol|h[1-6]|blockquote|pre|tr|td|th|table|figure|figcaption|section|article|dt|dd)\b[^>]*>/i';

    public function generate(string $html, int $words = 55): string
    {
        $html = (string) preg_replace('/<(script|style|noscript|template)\b[^>]*>.*?<\/\1\s*>/is', ' ', $html);
        $html = (string) preg_replace(self::BLOCK_BOUNDARY, ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $tokens = preg_split('/[\s\x{00A0}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($tokens) <= $words) {
            return implode(' ', $tokens);
        }

        return implode(' ', array_slice($tokens, 0, max(1, $words))).'…';
    }
}
