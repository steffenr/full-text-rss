<?php

declare(strict_types=1);

namespace App\Infrastructure\Language;

use App\Domain\Extraction\LanguageDetector;
use LanguageDetection\Language;

/**
 * N-gram detection via patrickschur/language-detection. Samples shorter than
 * MIN_SAMPLE characters are not detected; regional codes (pt-BR, zh-Hans)
 * are reduced to ISO 639-1.
 */
final class LanguageDetectorAdapter implements LanguageDetector
{
    private const int MIN_SAMPLE = 20;

    private const int MAX_SAMPLE = 2000;

    private ?Language $language = null;

    public function detect(string $text, ?string $declared = null, int $mode = 2): ?string
    {
        $declared = $this->normalise($declared);

        return match ($mode) {
            0 => null,
            1 => $declared,
            3 => $this->detectText($text) ?? $declared,
            default => $declared ?? $this->detectText($text),
        };
    }

    private function detectText(string $text): ?string
    {
        $sample = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($sample) < self::MIN_SAMPLE) {
            return null;
        }

        $this->language ??= new Language;
        $scores = $this->language->detect(mb_substr($sample, 0, self::MAX_SAMPLE))->close();
        $best = array_key_first($scores);

        return is_string($best) ? $this->normalise($best) : null;
    }

    private function normalise(?string $tag): ?string
    {
        if ($tag === null || preg_match('/^([a-z]{2})(?:[-_][a-z0-9]+)*$/i', trim($tag), $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }
}
