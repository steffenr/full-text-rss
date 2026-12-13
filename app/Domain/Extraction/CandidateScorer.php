<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Infrastructure\Html\HtmlDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * Scores block containers by the prose they own directly:
 *
 *   textLength + commas×10 + paragraphs×25 + class/id weight + semantic bonus
 *   − linkDensity×textLength
 *
 * "Own" text is paragraphs (and loose text) whose nearest block container is
 * the node itself, so a page wrapper never outscores the article it wraps.
 */
final class CandidateScorer
{
    private const string POSITIVE = '/article|body|content|entry|main|page|post|story|text/';

    private const string NEGATIVE = '/comment|combx|contact|foot|header|menu|meta|nav|shoutbox|sidebar|sponsor|ad-|agegate|pagination|pager|popup|related|scroll|share|shopping|tags|tool|widget/';

    private const array CONTAINERS = ['div', 'section', 'article', 'main', 'aside', 'td', 'body', 'header', 'footer', 'nav', 'li', 'blockquote', 'form'];

    private const string CANDIDATES = '//article | //main | //*[@role="main"] | //*[@itemprop="articleBody"] | //div | //section';

    private const int CLASS_WEIGHT = 25;

    private const int SEMANTIC_BONUS = 25;

    private const int MIN_SINGLE_PARAGRAPH_LENGTH = 250;

    public function score(DOMNode $node): float
    {
        return $this->candidate($node)->score;
    }

    /**
     * Candidates in descending score order; ties keep document order.
     *
     * @return list<Candidate>
     */
    public function rank(HtmlDocument $doc): array
    {
        $candidates = [];

        foreach ($doc->xpath(self::CANDIDATES) as $node) {
            [$paragraphs] = $this->ownText($node);

            if ($this->isSemantic($node) || $paragraphs >= 2 || ($paragraphs === 1 && $this->candidate($node)->textLength >= self::MIN_SINGLE_PARAGRAPH_LENGTH)) {
                $candidates[] = $this->candidate($node);
            }
        }

        usort($candidates, static fn (Candidate $a, Candidate $b): int => $b->score <=> $a->score);

        return $candidates;
    }

    public function candidate(DOMNode $node): Candidate
    {
        [$paragraphs, $text] = $this->ownText($node);
        $textLength = mb_strlen($text);
        $linkDensity = $this->linkDensity($node);

        $score = $textLength
            + substr_count($text, ',') * 10
            + $paragraphs * 25
            + $this->classWeight($node)
            + ($this->isSemantic($node) ? self::SEMANTIC_BONUS : 0)
            - $linkDensity * $textLength;

        return new Candidate($node, $score, $textLength, $linkDensity);
    }

    public function linkDensity(DOMNode $node): float
    {
        $total = mb_strlen($this->normalise($node->textContent));

        if ($total === 0 || $node->ownerDocument === null) {
            return 0.0;
        }

        $links = 0;

        foreach (new DOMXPath($node->ownerDocument)->query('.//a', $node) ?: [] as $link) {
            if ($link instanceof DOMNode) {
                $links += mb_strlen($this->normalise($link->textContent));
            }
        }

        return min(1.0, $links / $total);
    }

    public function classWeight(DOMNode $node): int
    {
        if (! $node instanceof DOMElement) {
            return 0;
        }

        $names = strtolower($node->getAttribute('class').' '.$node->getAttribute('id'));

        if (trim($names) === '') {
            return 0;
        }

        $weight = 0;

        if (preg_match(self::NEGATIVE, $names) === 1) {
            $weight -= self::CLASS_WEIGHT;
        }

        if (preg_match_all(self::POSITIVE, $names, $matches) > 0) {
            $weight += self::CLASS_WEIGHT * count(array_unique($matches[0]));
        }

        return $weight;
    }

    /**
     * Paragraph count and text owned by this node: <p> elements and loose
     * text whose nearest block container is the node.
     *
     * @return array{int, string}
     */
    private function ownText(DOMNode $node): array
    {
        $paragraphs = 0;
        $parts = [];

        $this->collect($node, $node, $paragraphs, $parts);

        return [$paragraphs, $this->normalise(implode(' ', $parts))];
    }

    /**
     * @param  list<string>  $parts
     */
    private function collect(DOMNode $root, DOMNode $current, int &$paragraphs, array &$parts): void
    {
        foreach ($current->childNodes as $child) {
            if ($child instanceof DOMText) {
                $text = $this->normalise($child->textContent);

                if ($text !== '') {
                    $parts[] = $text;
                }

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $name = strtolower($child->nodeName);

            if ($name === 'p' || $name === 'pre') {
                $text = $this->normalise($child->textContent);

                if ($text !== '') {
                    $paragraphs++;
                    $parts[] = $text;
                }

                continue;
            }

            if (in_array($name, self::CONTAINERS, true) || in_array($name, ['script', 'style', 'noscript', 'template'], true)) {
                continue;
            }

            $this->collect($root, $child, $paragraphs, $parts);
        }
    }

    private function isSemantic(DOMNode $node): bool
    {
        if (! $node instanceof DOMElement) {
            return false;
        }

        return in_array(strtolower($node->nodeName), ['article', 'main'], true)
            || $node->getAttribute('role') === 'main'
            || $node->getAttribute('itemprop') === 'articleBody';
    }

    private function normalise(string $text): string
    {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
