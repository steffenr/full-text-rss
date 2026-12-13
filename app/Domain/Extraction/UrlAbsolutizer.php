<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Url\Url;
use App\Domain\Url\UrlResolver;

/**
 * Absolute http(s) URLs for references found in article markup. Script,
 * mail and data references yield null; data: is allowed for images.
 */
final readonly class UrlAbsolutizer
{
    public function __construct(private UrlResolver $resolver = new UrlResolver) {}

    public function absolute(Url $base, string $reference, bool $image = false): ?string
    {
        $reference = trim($reference);

        if ($reference === '') {
            return null;
        }

        if (preg_match('/^data:/i', $reference) === 1) {
            return $image ? $reference : null;
        }

        $url = $this->resolver->resolve($base, $reference);

        return $url instanceof Url ? (string) $url : null;
    }
}
