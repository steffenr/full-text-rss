<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

/**
 * Finds the target of an HTML "redirect page": a small document whose
 * `<meta http-equiv="refresh" content="N; url=…">` sends the browser on
 * immediately. Slow refreshes (news sites reloading themselves) and large
 * documents (real articles that happen to carry the tag) are not redirects.
 */
final class MetaRefresh
{
    public const int MAX_DELAY_SECONDS = 5;

    public const int MAX_DOCUMENT_BYTES = 64 * 1024;

    /**
     * The raw target reference (possibly relative), or null when the page is
     * not a redirect page.
     */
    public static function target(string $html): ?string
    {
        if (strlen($html) > self::MAX_DOCUMENT_BYTES) {
            return null;
        }

        foreach (self::metaTags($html) as $tag) {
            $httpEquiv = self::attribute($tag, 'http-equiv');
            $content = self::attribute($tag, 'content');

            if ($httpEquiv === null || $content === null || strtolower(trim($httpEquiv)) !== 'refresh') {
                continue;
            }

            if (preg_match('/^\s*(\d+)(?:\.\d*)?\s*[;,]?\s*(?:url\s*=\s*)?(.*)$/is', $content, $parts) !== 1) {
                continue;
            }

            $target = trim($parts[2], " \t\n\r\0\x0B'\"");

            if ((int) $parts[1] <= self::MAX_DELAY_SECONDS && $target !== '') {
                return html_entity_decode($target, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function metaTags(string $html): array
    {
        return preg_match_all('/<meta\b[^>]*>/i', $html, $matches) > 0 ? $matches[0] : [];
    }

    private static function attribute(string $tag, string $name): ?string
    {
        $pattern = '/\b'.preg_quote($name, '/').'\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';

        if (preg_match($pattern, $tag, $match) !== 1) {
            return null;
        }

        return $match[1] !== '' ? $match[1] : (($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? ''));
    }
}
