<?php

declare(strict_types=1);

namespace App\Infrastructure\Html;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * A parsed page with a small, warning-free API over DOM and XPath. Mutable on
 * purpose: the cleaning stages edit the tree in place.
 */
final readonly class HtmlDocument
{
    private DOMXPath $xpath;

    private function __construct(
        private DOMDocument $document,
        private bool $html5,
        private HtmlParser $parser = new HtmlParser,
        private XPathEngine $engine = new XPathEngine,
        private HtmlSerializer $serializer = new HtmlSerializer,
    ) {
        $this->xpath = new DOMXPath($document);
    }

    /**
     * @param  string  $parser  `html5php` (default) or `libxml`; anything else means html5php
     */
    public static function fromHtml(string $html, string $parser = HtmlParser::HTML5): self
    {
        $html5 = $parser !== HtmlParser::LIBXML;
        $document = new HtmlParser()->parse($html, $html5 ? HtmlParser::HTML5 : HtmlParser::LIBXML);

        return new self($document, $html5);
    }

    /**
     * @return list<DOMNode>
     */
    public function xpath(string $expression, ?DOMNode $context = null): array
    {
        return $this->engine->query($this->xpath, $expression, $context);
    }

    public function first(string $expression, ?DOMNode $context = null): ?DOMNode
    {
        return $this->xpath($expression, $context)[0] ?? null;
    }

    /**
     * Text of the first match, whitespace collapsed; null when nothing matches
     * or the text is empty.
     */
    public function text(string $expression, ?DOMNode $context = null): ?string
    {
        $node = $this->first($expression, $context);

        if (! $node instanceof DOMNode) {
            return null;
        }

        $text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $node->textContent));

        return $text === '' ? null : $text;
    }

    /**
     * Inner HTML of the first match.
     */
    public function html(string $expression, ?DOMNode $context = null): ?string
    {
        $node = $this->first($expression, $context);

        return $node instanceof DOMNode ? $this->innerHtml($node) : null;
    }

    public function innerHtml(DOMNode $node): string
    {
        return $this->serializer->inner($node, $this->html5);
    }

    public function remove(?DOMNode $node): void
    {
        if ($node instanceof DOMNode) {
            $node->parentNode?->removeChild($node);
        }
    }

    public function replaceWith(DOMNode $node, string $html): void
    {
        $parent = $node->parentNode;

        if ($parent === null) {
            return;
        }

        $parent->replaceChild($this->parser->fragment($html, $this->document), $node);
    }

    public function body(): ?DOMElement
    {
        $body = $this->document->getElementsByTagName('body')->item(0);

        return $body instanceof DOMElement ? $body : null;
    }

    public function document(): DOMDocument
    {
        return $this->document;
    }

    public function isHtml5(): bool
    {
        return $this->html5;
    }

    /**
     * Outer HTML of a node, or the whole document. `$html5 = false` uses the
     * libxml serializer.
     */
    public function serialize(?DOMNode $node = null, bool $html5 = true): string
    {
        return $this->serializer->outer($node ?? $this->document, $html5);
    }
}
