<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use ValueError;

/**
 * Turns a response body into valid UTF-8. Precedence: byte-order mark, then
 * the Content-Type header, then a caller-declared charset, then an in-document
 * declaration (XML prolog or HTML meta), then UTF-8 if the bytes are valid,
 * else Windows-1252. Invalid bytes are substituted, never fatal.
 */
final class CharsetDecoder
{
    private const int SNIFF_BYTES = 4096;

    /**
     * Labels that browsers treat as a superset encoding, or that mbstring
     * spells differently.
     *
     * @var array<string, string>
     */
    private const array ALIASES = [
        'iso-8859-1' => 'Windows-1252',
        'iso8859-1' => 'Windows-1252',
        'latin1' => 'Windows-1252',
        'l1' => 'Windows-1252',
        'us-ascii' => 'Windows-1252',
        'ascii' => 'Windows-1252',
        'cp1252' => 'Windows-1252',
        'windows-1252' => 'Windows-1252',
        'shift_jis' => 'SJIS-win',
        'shift-jis' => 'SJIS-win',
        'sjis' => 'SJIS-win',
        'x-sjis' => 'SJIS-win',
        'ms_kanji' => 'SJIS-win',
        'windows-31j' => 'SJIS-win',
        'gb2312' => 'CP936',
        'gbk' => 'CP936',
        'euc-kr' => 'UHC',
        'ks_c_5601-1987' => 'UHC',
        'big5' => 'BIG-5',
        'utf8' => 'UTF-8',
    ];

    /** @var list<string>|null lowercased mbstring encodings and aliases */
    private static ?array $supported = null;

    /**
     * @param  array<string, list<string>|string>  $headers
     */
    public function toUtf8(string $body, array $headers = [], ?string $declared = null): string
    {
        [$body, $charset] = $this->stripBom($body);

        $charset ??= $this->fromHeaders($headers)
            ?? $this->normalise($declared)
            ?? $this->sniff($body);

        $charset ??= mb_check_encoding($body, 'UTF-8') ? 'UTF-8' : 'Windows-1252';

        $decoded = $charset === 'UTF-8'
            ? mb_scrub($body, 'UTF-8')
            : $this->convert($body, $charset);

        $decoded = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $decoded);

        return $this->rewriteXmlProlog($decoded);
    }

    /**
     * @return array{string, ?string}
     */
    private function stripBom(string $body): array
    {
        return match (true) {
            str_starts_with($body, "\xEF\xBB\xBF") => [substr($body, 3), 'UTF-8'],
            str_starts_with($body, "\xFF\xFE") => [substr($body, 2), 'UTF-16LE'],
            str_starts_with($body, "\xFE\xFF") => [substr($body, 2), 'UTF-16BE'],
            default => [$body, null],
        };
    }

    /**
     * @param  array<string, list<string>|string>  $headers
     */
    private function fromHeaders(array $headers): ?string
    {
        foreach ($headers as $name => $values) {
            if (strtolower($name) !== 'content-type') {
                continue;
            }

            foreach ((array) $values as $value) {
                if (preg_match('/charset\s*=\s*["\']?([\w.:\-]+)/i', $value, $matches) === 1) {
                    return $this->normalise($matches[1]);
                }
            }
        }

        return null;
    }

    private function sniff(string $body): ?string
    {
        $head = substr($body, 0, self::SNIFF_BYTES);

        $patterns = [
            '/^\s*<\?xml[^>]*\bencoding\s*=\s*["\']([\w.:\-]+)["\']/i',
            '/<meta[^>]+charset\s*=\s*["\']?([\w.:\-]+)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $head, $matches) === 1) {
                $charset = $this->normalise($matches[1]);

                if ($charset !== null) {
                    return $charset;
                }
            }
        }

        return null;
    }

    private function normalise(?string $label): ?string
    {
        if ($label === null) {
            return null;
        }

        $label = strtolower(trim($label));

        if ($label === '') {
            return null;
        }

        $charset = self::ALIASES[$label] ?? $label;

        if (strtoupper($charset) === 'UTF-8') {
            return 'UTF-8';
        }

        return in_array(strtolower($charset), $this->supported(), true) ? $charset : null;
    }

    /**
     * @return list<string>
     */
    private function supported(): array
    {
        if (self::$supported !== null) {
            return self::$supported;
        }

        $supported = [];

        foreach (mb_list_encodings() as $encoding) {
            $supported[] = strtolower($encoding);

            foreach (mb_encoding_aliases($encoding) as $alias) {
                $supported[] = strtolower($alias);
            }
        }

        return self::$supported = $supported;
    }

    private function convert(string $body, string $charset): string
    {
        try {
            $converted = mb_convert_encoding($body, 'UTF-8', $charset);
        } catch (ValueError) {
            $converted = false;
        }

        return mb_scrub($converted === false ? $body : $converted, 'UTF-8');
    }

    private function rewriteXmlProlog(string $body): string
    {
        return (string) preg_replace(
            '/^(\s*<\?xml[^>]*\bencoding\s*=\s*)(["\'])[\w.:\-]+\2/i',
            '$1$2UTF-8$2',
            $body,
            1,
        );
    }
}
