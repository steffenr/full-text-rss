<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\SitePattern\SitePattern;
use App\Infrastructure\Html\HtmlDocument;

/**
 * A page is a native ad when any `native_ad_clue` expression matches.
 * Must run before stripping, since clues often point at labels that strip
 * rules remove.
 */
final class NativeAdDetector
{
    public function detect(HtmlDocument $doc, SitePattern $pattern): bool
    {
        return array_any($pattern->nativeAdClue, fn (string $expression): bool => $doc->xpath($expression) !== []);
    }
}
