<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;
use DOMElement;
use DOMNode;

/**
 * Makes images portable: lazy-load attributes become src/srcset, every URL is
 * absolute, unusable sources are dropped, and only presentational attributes
 * remain. With images disabled, images and picture elements are removed.
 */
final readonly class ImageNormalizer
{
    private const array LAZY_SRC = ['data-src', 'data-original', 'data-lazy-src', 'data-url', 'data-hi-res-src'];

    private const array LAZY_SRCSET = ['data-srcset', 'data-lazy-srcset'];

    private const array KEEP_ATTRIBUTES = ['src', 'srcset', 'sizes', 'alt', 'title', 'width', 'height'];

    public function __construct(private UrlAbsolutizer $absolutizer = new UrlAbsolutizer) {}

    public function normalise(HtmlDocument $doc, DOMNode $body, Url $base, bool $keepImages): void
    {
        if (! $keepImages) {
            foreach ($doc->xpath('descendant-or-self::picture | descendant-or-self::img', $body) as $node) {
                $doc->remove($node);
            }

            return;
        }

        foreach ($doc->xpath('descendant-or-self::img', $body) as $image) {
            if ($image instanceof DOMElement) {
                $this->image($doc, $image, $base);
            }
        }

        foreach ($doc->xpath('descendant-or-self::picture/source', $body) as $source) {
            if ($source instanceof DOMElement) {
                $this->srcset($source, $base);
            }
        }
    }

    private function image(HtmlDocument $doc, DOMElement $image, Url $base): void
    {
        foreach (self::LAZY_SRC as $attribute) {
            if (trim($image->getAttribute($attribute)) !== '') {
                $image->setAttribute('src', $image->getAttribute($attribute));

                break;
            }
        }

        foreach (self::LAZY_SRCSET as $attribute) {
            if (trim($image->getAttribute($attribute)) !== '') {
                $image->setAttribute('srcset', $image->getAttribute($attribute));

                break;
            }
        }

        $src = $this->absolutizer->absolute($base, $image->getAttribute('src'), true);

        if ($src === null) {
            $doc->remove($image);

            return;
        }

        $image->setAttribute('src', $src);
        $this->srcset($image, $base);

        foreach (iterator_to_array($image->attributes) as $attribute) {
            if (! in_array(strtolower($attribute->nodeName), self::KEEP_ATTRIBUTES, true)) {
                $image->removeAttribute($attribute->nodeName);
            }
        }
    }

    /**
     * Absolutise each srcset candidate; if any cannot be, drop srcset and
     * sizes so the plain src stays authoritative.
     */
    private function srcset(DOMElement $element, Url $base): void
    {
        $srcset = trim($element->getAttribute('srcset'));

        if ($srcset === '') {
            $element->removeAttribute('srcset');

            return;
        }

        $candidates = [];

        foreach (preg_split('/,\s+/', $srcset) ?: [] as $candidate) {
            $parts = preg_split('/\s+/', trim($candidate), 2) ?: [];
            $url = $this->absolutizer->absolute($base, $parts[0] ?? '');

            if ($url === null) {
                $element->removeAttribute('srcset');
                $element->removeAttribute('sizes');

                return;
            }

            $candidates[] = isset($parts[1]) ? $url.' '.$parts[1] : $url;
        }

        $element->setAttribute('srcset', implode(', ', $candidates));
    }
}
