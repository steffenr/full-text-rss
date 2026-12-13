<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Extraction\DebugMode;
use App\Domain\Extraction\LinkMode;
use App\Domain\Extraction\ParserName;
use App\Domain\Feed\FeedFormat;
use App\Domain\Url\AcceptMode;

/**
 * Every value the legacy feed endpoint accepts, parsed permissively: junk in
 * means the legacy default out, never an exception.
 */
final readonly class FeedRequest
{
    public function __construct(
        public string $url,
        public ?string $key,
        public ?string $hash,
        public bool $keyRedirect,
        public int $max,
        public LinkMode $links,
        public bool $images,
        public ?bool $content,
        public ?bool $summary,
        public ?bool $excludeOnFail,
        public ?int $language,
        public FeedFormat $format,
        public ?string $callback,
        public ?bool $xss,
        public ?ParserName $parser,
        public ?string $proxy,
        public bool $useEffectiveUrl,
        public bool $useExtractedTitle,
        public ?string $siteConfig,
        public DebugMode $debug,
        public AcceptMode $accept,
        public ?string $inputHtml,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  raw query/body input (may contain list keys)
     */
    public static function fromArray(array $input): self
    {
        return new self(
            url: self::text($input['url'] ?? null) ?? '',
            key: self::text($input['key'] ?? null),
            hash: self::text($input['hash'] ?? null),
            keyRedirect: self::flag($input['key_redirect'] ?? null, true),
            max: self::limit($input['max'] ?? $input['l'] ?? null),
            links: self::links($input['links'] ?? null),
            images: self::images($input['images'] ?? null),
            content: self::triState($input['content'] ?? null),
            summary: self::triState($input['summary'] ?? null),
            excludeOnFail: self::triState($input['exc'] ?? null),
            language: self::language($input['lang'] ?? null),
            format: FeedFormat::fromLegacy(self::text($input['format'] ?? null)),
            callback: self::text($input['callback'] ?? null),
            xss: self::triState($input['xss'] ?? null),
            parser: ParserName::fromLegacy(self::text($input['parser'] ?? null)),
            proxy: self::text($input['proxy'] ?? null),
            useEffectiveUrl: self::flag($input['use_effective_url'] ?? null, false),
            useExtractedTitle: self::flag($input['use_extracted_title'] ?? null, false),
            siteConfig: self::text($input['siteconfig'] ?? null),
            debug: DebugMode::fromLegacy(self::text($input['debug'] ?? null)),
            accept: self::accept($input['accept'] ?? null, $input['html'] ?? null),
            inputHtml: self::raw($input['inputhtml'] ?? null),
        );
    }

    /**
     * Scalar query values only; arrays, objects and booleans are ignored the
     * way the original's string casts ignored them.
     */
    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function raw(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function flag(mixed $value, bool $default): bool
    {
        $text = self::text($value);

        if ($text === null) {
            return $default;
        }

        return match (mb_strtolower($text)) {
            '0', 'false', 'no', 'off' => false,
            '1', 'true', 'yes', 'on' => true,
            default => $default,
        };
    }

    private static function triState(mixed $value): ?bool
    {
        $text = self::text($value);

        if ($text === null) {
            return null;
        }

        return match (mb_strtolower($text)) {
            '0', 'false', 'no', 'off' => false,
            '1', 'true', 'yes', 'on' => true,
            default => null,
        };
    }

    private static function limit(mixed $value): int
    {
        $text = self::text($value);

        if ($text === null || ! is_numeric($text)) {
            return self::configuredInt('fulltext.default_entries', 5);
        }

        return max(1, (int) $text);
    }

    private static function links(mixed $value): LinkMode
    {
        $text = self::text($value);

        if ($text !== null) {
            $parsed = LinkMode::fromLegacy($text);

            if ($parsed instanceof LinkMode) {
                return $parsed;
            }
        }

        $configured = config('fulltext.links');

        if (is_string($configured)) {
            $parsed = LinkMode::fromLegacy($configured);

            if ($parsed instanceof LinkMode) {
                return $parsed;
            }
        }

        return LinkMode::Preserve;
    }

    private static function images(mixed $value): bool
    {
        $configured = config('fulltext.images');

        return self::flag($value, is_bool($configured) ? $configured : true);
    }

    private static function language(mixed $value): ?int
    {
        $text = self::text($value);

        if ($text === null || ! ctype_digit($text)) {
            return null;
        }

        $language = (int) $text;

        return $language <= 3 ? $language : null;
    }

    private static function accept(mixed $accept, mixed $html): AcceptMode
    {
        $text = self::text($accept);

        if ($text !== null) {
            $mode = AcceptMode::fromLegacy($text);

            if ($mode !== AcceptMode::Auto || mb_strtolower($text) === AcceptMode::Auto->value) {
                return $mode;
            }
        }

        return self::flag($html, false) ? AcceptMode::Html : AcceptMode::Auto;
    }

    private static function configuredInt(string $key, int $default): int
    {
        $configured = config($key);

        return is_numeric($configured) ? (int) $configured : $default;
    }
}
