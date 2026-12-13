<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Infrastructure\Html\HtmlDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Removes boilerplate from an extracted body, in place: non-content tags,
 * net-negative class/id blocks, hidden nodes, dense link blocks, empty
 * nodes and redundant wrappers; strips style/event attributes and collapses
 * whitespace outside preformatted text. The root node itself is never removed.
 */
final readonly class ContentCleaner
{
    private const array REMOVE_TAGS = [
        'script', 'style', 'noscript', 'template', 'iframe', 'object', 'embed', 'form', 'input',
        'button', 'select', 'textarea', 'link', 'meta', 'nav', 'aside', 'footer', 'dialog',
    ];

    private const array LINK_DENSITY_TAGS = ['div', 'section', 'ul', 'ol', 'p', 'table', 'header'];

    private const array KEEP_WHEN_EMPTY = ['img', 'picture', 'video', 'audio', 'source', 'br', 'hr', 'td', 'th', 'iframe'];

    private const array UNWRAP_TAGS = ['div', 'section', 'span'];

    private const array PREFORMATTED = ['pre', 'code', 'textarea'];

    private const float MAX_LINK_DENSITY = 0.5;

    private const int MIN_WORDS_FOR_LINK_BLOCK = 50;

    public function __construct(private CandidateScorer $scorer = new CandidateScorer) {}

    /**
     * @param  bool  $prune  false (pattern `prune: no`) skips the class/id and
     *                       link-density heuristics; safe removals still apply
     */
    public function clean(HtmlDocument $doc, DOMNode $root, bool $prune = true): void
    {
        $this->removeTags($doc, $root);
        $this->removeHidden($doc, $root);

        if ($prune) {
            $this->removeNegativeBlocks($doc, $root);
            $this->removeLinkBlocks($doc, $root);
        }

        $this->stripAttributes($doc, $root);
        $this->removeEmpty($doc, $root);
        $this->unwrap($doc, $root);
        $this->collapseWhitespace($root);
    }

    private function removeTags(HtmlDocument $doc, DOMNode $root): void
    {
        $expression = './/'.implode(' | .//', self::REMOVE_TAGS);

        foreach ($doc->xpath($expression, $root) as $node) {
            $doc->remove($node);
        }
    }

    private function removeHidden(HtmlDocument $doc, DOMNode $root): void
    {
        $expression = './/*[@hidden or @aria-hidden="true"'
            .' or contains(translate(@style, " ", ""), "display:none")'
            .' or contains(translate(@style, " ", ""), "visibility:hidden")]';

        foreach ($doc->xpath($expression, $root) as $node) {
            if (strtolower($node->nodeName) !== 'img') {
                $doc->remove($node);
            }
        }
    }

    private function removeNegativeBlocks(HtmlDocument $doc, DOMNode $root): void
    {
        foreach ($doc->xpath('.//*[@class or @id]', $root) as $node) {
            if ($node->parentNode !== null && $this->scorer->classWeight($node) < 0) {
                $doc->remove($node);
            }
        }
    }

    private function removeLinkBlocks(HtmlDocument $doc, DOMNode $root): void
    {
        $expression = './/'.implode(' | .//', self::LINK_DENSITY_TAGS);

        foreach ($doc->xpath($expression, $root) as $node) {
            if ($node->parentNode === null) {
                continue;
            }

            $words = str_word_count($node->textContent);

            if ($words > 0 && $words < self::MIN_WORDS_FOR_LINK_BLOCK && $this->scorer->linkDensity($node) > self::MAX_LINK_DENSITY) {
                $doc->remove($node);
            }
        }
    }

    private function stripAttributes(HtmlDocument $doc, DOMNode $root): void
    {
        foreach ($doc->xpath('descendant-or-self::*', $root) as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            foreach (iterator_to_array($node->attributes ?? []) as $attribute) {
                $name = strtolower($attribute->nodeName);

                if ($name === 'style' || str_starts_with($name, 'on')) {
                    $node->removeAttribute($attribute->nodeName);
                }
            }
        }
    }

    /**
     * Bottom-up so that a wrapper emptied by removing its children goes too.
     */
    private function removeEmpty(HtmlDocument $doc, DOMNode $root): void
    {
        foreach (array_reverse($doc->xpath('.//*', $root)) as $node) {
            if (in_array(strtolower($node->nodeName), self::KEEP_WHEN_EMPTY, true)) {
                continue;
            }

            if (trim(str_replace("\u{00A0}", ' ', $node->textContent)) === '' && ! $this->containsMedia($doc, $node)) {
                $doc->remove($node);
            }
        }
    }

    /**
     * A div/section/span with no text of its own and exactly one element
     * child is replaced by that child.
     */
    private function unwrap(HtmlDocument $doc, DOMNode $root): void
    {
        foreach (array_reverse($doc->xpath('.//div | .//section | .//span', $root)) as $node) {
            if (! $node instanceof DOMElement || ! in_array(strtolower($node->nodeName), self::UNWRAP_TAGS, true)) {
                continue;
            }

            $only = $this->onlyElementChild($node);

            if ($only instanceof DOMElement && $node->parentNode !== null && $node->attributes->length === 0) {
                $node->parentNode->replaceChild($only, $node);
            }
        }
    }

    private function onlyElementChild(DOMElement $node): ?DOMElement
    {
        $only = null;

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText && trim($child->textContent) === '') {
                continue;
            }

            if (! $child instanceof DOMElement || $only !== null) {
                return null;
            }

            $only = $child;
        }

        return $only;
    }

    private function collapseWhitespace(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) {
                $child->data = (string) preg_replace('/[ \t\r\n\f]+/', ' ', $child->data);

                continue;
            }

            if ($child instanceof DOMElement && ! in_array(strtolower($child->nodeName), self::PREFORMATTED, true)) {
                $this->collapseWhitespace($child);
            }
        }
    }

    private function containsMedia(HtmlDocument $doc, DOMNode $node): bool
    {
        if (in_array(strtolower($node->nodeName), ['img', 'picture', 'video', 'audio'], true)) {
            return true;
        }

        return $doc->xpath('.//img | .//picture | .//video | .//audio', $node) !== [];
    }
}
