<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Infrastructure\Html\HtmlDocument;
use DOMElement;
use DOMNode;

/**
 * Picks the best-scoring candidate and widens it with siblings that look like
 * more of the same article (same class, or prose-heavy with few links).
 * Falls back to <body>; returns null when the page has no text at all.
 */
final readonly class BodyDetector
{
    private const float SIBLING_SHARE = 0.2;

    private const float SIBLING_MAX_LINK_DENSITY = 0.25;

    private const float SIBLING_MIN_SCORE = 10.0;

    public function __construct(private CandidateScorer $scorer = new CandidateScorer) {}

    public function detect(HtmlDocument $doc): ?DOMNode
    {
        $ranked = $this->scorer->rank($doc);
        $winner = $ranked[0] ?? null;

        if (! $winner instanceof Candidate || $winner->score <= 0) {
            $body = $doc->body();

            return $body instanceof DOMElement && trim($body->textContent) !== '' ? $body : null;
        }

        $siblings = $this->relatedSiblings($winner);

        if ($siblings === []) {
            return $winner->node;
        }

        $wrapper = $doc->document()->createElement('div');

        foreach ($this->inDocumentOrder($winner->node, $siblings) as $node) {
            $wrapper->appendChild($node->cloneNode(true));
        }

        return $wrapper;
    }

    /**
     * @return list<DOMNode>
     */
    private function relatedSiblings(Candidate $winner): array
    {
        $parent = $winner->node->parentNode;

        if ($parent === null) {
            return [];
        }

        $winnerClass = $winner->node instanceof DOMElement ? trim($winner->node->getAttribute('class')) : '';
        $threshold = max(self::SIBLING_MIN_SCORE, $winner->score * self::SIBLING_SHARE);
        $siblings = [];

        foreach ($parent->childNodes as $sibling) {
            if (! $sibling instanceof DOMElement || $sibling->isSameNode($winner->node)) {
                continue;
            }

            $sameClass = $winnerClass !== '' && trim($sibling->getAttribute('class')) === $winnerClass;
            $candidate = $this->scorer->candidate($sibling);
            $looksRelated = $candidate->score >= $threshold
                && $candidate->linkDensity < self::SIBLING_MAX_LINK_DENSITY
                && $this->scorer->classWeight($sibling) >= 0;

            if ($sameClass || $looksRelated) {
                $siblings[] = $sibling;
            }
        }

        return $siblings;
    }

    /**
     * @param  list<DOMNode>  $siblings
     * @return list<DOMNode>
     */
    private function inDocumentOrder(DOMNode $winner, array $siblings): array
    {
        $included = [$winner, ...$siblings];
        $ordered = [];

        foreach ($winner->parentNode->childNodes ?? [] as $child) {
            foreach ($included as $node) {
                if ($child->isSameNode($node)) {
                    $ordered[] = $child;
                }
            }
        }

        return $ordered;
    }
}
