<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;
use DOMElement;
use DOMNode;

/**
 * Link rewriting per the legacy `links` parameter:
 * - preserve: absolutise hrefs (mailto: kept as-is);
 * - remove: unwrap every anchor, keeping its text;
 * - footnotes: unwrap anchors, append "[n]" and a numbered URL list
 *   (same-page #fragment links are unwrapped without a number).
 * Script links are unwrapped in every mode.
 */
final readonly class LinkHandler
{
    public function __construct(private UrlAbsolutizer $absolutizer = new UrlAbsolutizer) {}

    public function handle(HtmlDocument $doc, DOMNode $body, LinkMode $mode, Url $base): void
    {
        $footnotes = new Footnotes;

        foreach ($doc->xpath('descendant-or-self::a', $body) as $anchor) {
            if (! $anchor instanceof DOMElement) {
                continue;
            }

            $href = trim($anchor->getAttribute('href'));

            if (preg_match('/^mailto:/i', $href) === 1) {
                if ($mode === LinkMode::Remove) {
                    $this->unwrap($anchor);
                }

                continue;
            }

            if (str_starts_with($href, '#') && $mode === LinkMode::Footnotes) {
                $this->unwrap($anchor);

                continue;
            }

            $absolute = $href === '' ? null : $this->absolutizer->absolute($base, $href);

            if ($absolute === null) {
                if ($href !== '') {
                    $this->unwrap($anchor);
                }

                continue;
            }

            match ($mode) {
                LinkMode::Preserve => $anchor->setAttribute('href', $absolute),
                LinkMode::Remove => $this->unwrap($anchor),
                LinkMode::Footnotes => $this->footnote($anchor, $absolute, $footnotes),
            };
        }

        if ($mode === LinkMode::Footnotes && ! $footnotes->isEmpty() && $body->ownerDocument !== null) {
            $body->appendChild($footnotes->render($body->ownerDocument));
        }
    }

    private function footnote(DOMElement $anchor, string $url, Footnotes $footnotes): void
    {
        $document = $anchor->ownerDocument;

        if ($document !== null) {
            $marker = sprintf(' [%d]', $footnotes->number($url));
            $anchor->parentNode?->insertBefore($document->createTextNode($marker), $anchor->nextSibling);
        }

        $this->unwrap($anchor);
    }

    private function unwrap(DOMElement $anchor): void
    {
        $parent = $anchor->parentNode;

        if ($parent === null) {
            return;
        }

        while ($anchor->firstChild !== null) {
            $parent->insertBefore($anchor->firstChild, $anchor);
        }

        $parent->removeChild($anchor);
    }
}
