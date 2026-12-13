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

    private const int CLIMB_MIN_GAINED = 2;

    public function __construct(private CandidateScorer $scorer = new CandidateScorer) {}

    public function detect(HtmlDocument $doc): ?DOMNode
    {
        $ranked = $this->scorer->rank($doc);
        $winner = $ranked[0] ?? null;

        if (! $winner instanceof Candidate || $winner->score <= 0) {
            $body = $doc->body();

            return $body instanceof DOMElement && trim($body->textContent) !== '' ? $body : null;
        }

        $winner = $this->climb($winner, $ranked);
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
     * Long documents split into (nested) sections make one section win while
     * its neighbours hold the rest of the text. Walk up while the parent adds
     * at least two more strong, prose-like candidates and is itself neither
     * boilerplate nor link-heavy; a wrapper that adds nothing stops the climb.
     *
     * @param  list<Candidate>  $ranked
     */
    private function climb(Candidate $winner, array $ranked): Candidate
    {
        $threshold = max(self::SIBLING_MIN_SCORE, $winner->score * self::SIBLING_SHARE);
        $strong = array_values(array_filter(
            $ranked,
            fn (Candidate $candidate): bool => $candidate->score >= $threshold
                && $candidate->linkDensity < self::SIBLING_MAX_LINK_DENSITY
                && $this->scorer->classWeight($candidate->node) >= 0,
        ));
        $node = $winner->node;

        while (($parent = $node->parentNode) instanceof DOMElement && ! in_array($parent->tagName, ['body', 'html'], true)) {
            $gained = $this->countInside($parent, $strong) - $this->countInside($node, $strong);

            if ($gained < self::CLIMB_MIN_GAINED
                || $this->scorer->classWeight($parent) < 0
                || $this->scorer->linkDensity($parent) >= self::SIBLING_MAX_LINK_DENSITY) {
                break;
            }

            $node = $parent;
        }

        return $node->isSameNode($winner->node) ? $winner : $this->scorer->candidate($node);
    }

    /**
     * @param  list<Candidate>  $candidates
     */
    private function countInside(DOMNode $container, array $candidates): int
    {
        $count = 0;

        foreach ($candidates as $candidate) {
            for ($node = $candidate->node; $node instanceof DOMNode; $node = $node->parentNode) {
                if ($node->isSameNode($container)) {
                    $count++;

                    break;
                }
            }
        }

        return $count;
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
