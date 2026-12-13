<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

interface LanguageDetector
{
    /**
     * ISO 639-1 language of the text.
     *
     * Modes: 0 = never, 1 = declared only, 2 = declared then detect,
     * 3 = always detect (declared only as a fallback).
     */
    public function detect(string $text, ?string $declared = null, int $mode = 2): ?string;
}
