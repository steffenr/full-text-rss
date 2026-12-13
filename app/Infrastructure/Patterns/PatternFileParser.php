<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

use App\Domain\Extraction\ParserName;
use App\Domain\SitePattern\Directive;
use App\Domain\SitePattern\SitePattern;

/**
 * Reads the line-based site-pattern format: `directive: value`, `#` comments,
 * repeated directives accumulate, plus the `name(argument): value` shorthand
 * for replace_string and http_header. Never throws: unknown or malformed
 * lines are skipped (PatternValidator reports them).
 */
final class PatternFileParser
{
    public function parse(string $content): SitePattern
    {
        $lists = [];
        $flags = [];
        $headers = [];
        $conditions = [];
        $find = [];
        $replace = [];
        $pendingFind = null;
        $lastLink = null;
        $parser = null;

        foreach (self::tokenize($content) as $token) {
            if (isset($token['error'])) {
                continue;
            }

            $directive = Directive::tryFrom($token['directive']);

            if ($directive === null) {
                continue;
            }

            $value = $token['value'];
            $argument = $token['argument'];

            if ($argument !== null && $directive !== Directive::ReplaceString && $directive !== Directive::HttpHeader) {
                continue;
            }

            if ($value === '' && $directive !== Directive::ReplaceString) {
                continue;
            }

            switch (true) {
                case $directive->isBoolean():
                    $flags[$directive->value] = Directive::booleanValue($value) ?? ($flags[$directive->value] ?? null);
                    break;

                case $directive === Directive::Parser:
                    $parser = ParserName::fromLegacy($value) ?? $parser;
                    break;

                case $directive === Directive::HttpHeader:
                    $header = $this->header($argument, $value);

                    if ($header !== null) {
                        $headers[$header[0]] = $header[1];
                    }

                    break;

                case $directive === Directive::IfPageContains:
                    if ($lastLink !== null) {
                        $conditions[$lastLink] = $value;
                    }

                    break;

                case $directive === Directive::FindString:
                    $pendingFind = $value;
                    break;

                case $directive === Directive::ReplaceString:
                    $needle = $argument ?? $pendingFind;

                    if ($needle !== null && $needle !== '') {
                        $find[] = $needle;
                        $replace[] = $value;
                    }

                    if ($argument === null) {
                        $pendingFind = null;
                    }

                    break;

                default:
                    $lists[$directive->value][] = $value;

                    if ($directive->isLink()) {
                        $lastLink = $value;
                    }
            }
        }

        $list = static fn (Directive $directive): array => array_values(array_unique($lists[$directive->value] ?? []));

        return new SitePattern(
            title: $list(Directive::Title),
            body: $list(Directive::Body),
            author: $list(Directive::Author),
            date: $list(Directive::Date),
            strip: $list(Directive::Strip),
            stripIdOrClass: $list(Directive::StripIdOrClass),
            stripImageSrc: $list(Directive::StripImageSrc),
            nativeAdClue: $list(Directive::NativeAdClue),
            httpHeader: $headers,
            tidy: $flags[Directive::Tidy->value] ?? null,
            prune: $flags[Directive::Prune->value] ?? null,
            autodetectOnFailure: $flags[Directive::AutodetectOnFailure->value] ?? null,
            singlePageLink: $list(Directive::SinglePageLink),
            nextPageLink: $list(Directive::NextPageLink),
            singlePageLinkInFeed: $list(Directive::SinglePageLinkInFeed),
            ifPageContains: $conditions,
            findString: $find,
            replaceString: $replace,
            insertDetectedImage: $flags[Directive::InsertDetectedImage->value] ?? null,
            parser: $parser,
            testUrl: $list(Directive::TestUrl),
            testContains: $list(Directive::TestContains),
        );
    }

    /**
     * Split content into directive tokens. Comment and blank lines are
     * dropped; lines that are not `name: value` become error tokens.
     *
     * @return list<array{line: int, directive: string, argument: ?string, value: string}|array{line: int, error: string}>
     */
    public static function tokenize(string $content): array
    {
        $tokens = [];
        $lines = preg_split('/\r\n|\r|\n/', $content);

        foreach ($lines === false ? [] : $lines as $index => $raw) {
            $line = trim($raw);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('/^([a-z_]+)\((.+?)\)\s*:\s?(.*)$/i', $line, $matches) === 1) {
                $tokens[] = [
                    'line' => $index + 1,
                    'directive' => strtolower($matches[1]),
                    'argument' => $matches[2],
                    'value' => trim($matches[3]),
                ];

                continue;
            }

            if (preg_match('/^([a-z_]+)\s*:(.*)$/i', $line, $matches) === 1) {
                $tokens[] = [
                    'line' => $index + 1,
                    'directive' => strtolower($matches[1]),
                    'argument' => null,
                    'value' => trim($matches[2]),
                ];

                continue;
            }

            $tokens[] = ['line' => $index + 1, 'error' => 'expected "directive: value"'];
        }

        return $tokens;
    }

    /**
     * @return array{string, string}|null
     */
    private function header(?string $argument, string $value): ?array
    {
        if ($argument !== null) {
            $name = trim($argument);

            return $name === '' ? null : [$name, $value];
        }

        $parts = explode(':', $value, 2);

        if (count($parts) !== 2 || trim($parts[0]) === '') {
            return null;
        }

        return [trim($parts[0]), trim($parts[1])];
    }
}
