<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * Safe resolution for references found in crawled content: unusable schemes
 * become null instead of exceptions so a single bad link never aborts a page.
 */
final readonly class UrlResolver
{
    public function resolve(Url $base, string $reference): ?Url
    {
        try {
            return $base->resolve($reference);
        } catch (InvalidUrl) {
            return null;
        }
    }
}
