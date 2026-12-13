<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;
use DateTimeImmutable;
use DOMAttr;
use DOMElement;
use DOMNode;
use Exception;

/**
 * Applies a site pattern to a parsed page: removes strip/strip_id_or_class/
 * strip_image_src matches from the whole document, then evaluates the field
 * expressions in order (first non-empty match wins).
 */
final readonly class PatternApplicator
{
    public function __construct(private UrlAbsolutizer $absolutizer = new UrlAbsolutizer) {}

    public function apply(HtmlDocument $doc, SitePattern $pattern, Url $url): PatternResult
    {
        $debug = $this->strip($doc, $pattern);
        $body = $this->body($doc, $pattern->body);

        if ($pattern->body !== []) {
            $debug[] = $body instanceof DOMNode ? 'pattern body matched' : 'pattern body did not match';
        }

        return new PatternResult(
            title: $this->firstText($doc, $pattern->title),
            body: $body,
            author: $this->author($doc, $pattern->author),
            date: $this->date($this->firstText($doc, $pattern->date)),
            nextPageUrl: $this->link($doc, $pattern, $pattern->nextPageLink, $url),
            singlePageUrl: $this->link($doc, $pattern, $pattern->singlePageLink, $url),
            debug: $debug,
        );
    }

    /**
     * URL of the first matching link expression whose if_page_contains
     * condition (if any) holds on this page.
     *
     * @param  list<string>  $expressions
     */
    public function link(HtmlDocument $doc, SitePattern $pattern, array $expressions, Url $base): ?string
    {
        foreach ($expressions as $expression) {
            $condition = $pattern->ifPageContains[$expression] ?? null;

            if ($condition !== null && $doc->xpath($condition) === []) {
                continue;
            }

            foreach ($doc->xpath($expression) as $node) {
                $reference = $node instanceof DOMElement ? $node->getAttribute('href') : $node->textContent;
                $absolute = $this->absolutizer->absolute($base, $reference);

                if ($absolute !== null) {
                    return $absolute;
                }
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function strip(HtmlDocument $doc, SitePattern $pattern): array
    {
        $removed = 0;

        foreach ($pattern->strip as $expression) {
            foreach ($doc->xpath($expression) as $node) {
                $doc->remove($node instanceof DOMAttr ? $node->ownerElement : $node);
                $removed++;
            }
        }

        foreach ($pattern->stripIdOrClass as $token) {
            $literal = $this->literal($token);

            foreach ($doc->xpath(sprintf('//*[contains(@class, %1$s) or contains(@id, %1$s)]', $literal)) as $node) {
                $doc->remove($node);
                $removed++;
            }
        }

        foreach ($pattern->stripImageSrc as $fragment) {
            foreach ($doc->xpath(sprintf('//img[contains(@src, %s)]', $this->literal($fragment))) as $node) {
                $doc->remove($node);
                $removed++;
            }
        }

        return $removed > 0 ? [sprintf('pattern stripped %d node(s)', $removed)] : [];
    }

    /**
     * @param  list<string>  $expressions
     */
    private function body(HtmlDocument $doc, array $expressions): ?DOMNode
    {
        foreach ($expressions as $expression) {
            $elements = array_values(array_filter(
                $doc->xpath($expression),
                static fn (DOMNode $node): bool => $node instanceof DOMElement,
            ));

            if ($elements === []) {
                continue;
            }

            if (count($elements) === 1) {
                return $elements[0];
            }

            $wrapper = $doc->document()->createElement('div');

            foreach ($elements as $element) {
                $wrapper->appendChild($element->cloneNode(true));
            }

            return $wrapper;
        }

        return null;
    }

    /**
     * @param  list<string>  $expressions
     */
    private function firstText(HtmlDocument $doc, array $expressions): ?string
    {
        foreach ($expressions as $expression) {
            $text = $doc->text($expression);

            if ($text !== null) {
                return $text;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $expressions
     */
    private function author(HtmlDocument $doc, array $expressions): ?string
    {
        foreach ($expressions as $expression) {
            $names = [];

            foreach ($doc->xpath($expression) as $node) {
                $text = (string) preg_replace('/^\s*by\s+/iu', '', $node->textContent);

                foreach (preg_split('/\s+and\s+|\s*[,;]\s*/iu', $text) ?: [] as $name) {
                    $name = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $name));

                    if ($name !== '' && ! in_array($name, $names, true)) {
                        $names[] = $name;
                    }
                }
            }

            if ($names !== []) {
                return implode(', ', $names);
            }
        }

        return null;
    }

    private function date(?string $text): ?DateTimeImmutable
    {
        if ($text === null) {
            return null;
        }

        $timestamp = strtotime($text);

        if ($timestamp !== false) {
            return new DateTimeImmutable('@'.$timestamp);
        }

        try {
            return new DateTimeImmutable($text);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * An XPath string literal for arbitrary text (handles both quote kinds).
     */
    private function literal(string $value): string
    {
        if (! str_contains($value, '"')) {
            return '"'.$value.'"';
        }

        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return 'concat("'.str_replace('"', '", \'"\', "', $value).'")';
    }
}
