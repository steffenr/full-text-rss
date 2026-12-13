<?php

declare(strict_types=1);

namespace App\Application\Parity;

use App\Domain\Extraction\ExtractionResult;

/**
 * Scores an extraction against a legacy-oracle expectation: token recall of
 * the expected text, exact metadata where the oracle had a value, and the
 * absence of hand-labelled boilerplate markers.
 */
final class ParityComparator
{
    public function compare(ParityExpectation $expectation, ExtractionResult $result): ParityReport
    {
        $expected = $this->tokens($expectation->expectedText);
        $actual = $this->tokens($result->bodyHtml);
        $recall = $this->recall($expected, $actual);
        $mismatches = $this->metadataMismatches($expectation, $result);
        $violations = $this->boilerplateViolations($expectation->boilerplateMarkers, $result->bodyHtml);
        $emptyBody = trim(strip_tags($result->bodyHtml)) === '';

        return new ParityReport(
            passed: ! $emptyBody && $recall >= $expectation->minRecall && $mismatches === [] && $violations === [],
            recall: $recall,
            missingTokens: $this->missing($expected, $actual),
            metadataMismatches: $mismatches,
            boilerplateViolations: $violations,
            emptyBody: $emptyBody,
            minRecall: $expectation->minRecall,
        );
    }

    /**
     * @return list<string>
     */
    public function tokens(string $html): array
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($tokens));
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $actual
     */
    public function recall(array $expected, array $actual): float
    {
        $expected = array_unique($expected);
        $found = array_intersect($expected, array_unique($actual));

        return round(count($found) / max(1, count($expected)), 4);
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $actual
     * @return list<string>
     */
    public function missing(array $expected, array $actual): array
    {
        return array_values(array_diff(array_unique($expected), $actual));
    }

    /**
     * @return array<string, array{expected: string, actual: ?string}>
     */
    private function metadataMismatches(ParityExpectation $expectation, ExtractionResult $result): array
    {
        $pairs = [
            'title' => [$expectation->title, $result->title === '' ? null : $result->title],
            'author' => [$expectation->author, $result->author],
            'date' => [$this->day($expectation->date), $result->date?->format('Y-m-d')],
            'language' => [$expectation->language, $result->language],
        ];
        $mismatches = [];

        foreach ($pairs as $field => [$expected, $actual]) {
            if ($expected !== null && $expected !== $actual) {
                $mismatches[$field] = ['expected' => $expected, 'actual' => $actual];
            }
        }

        return $mismatches;
    }

    /**
     * @param  list<string>  $markers
     * @return list<string>
     */
    private function boilerplateViolations(array $markers, string $html): array
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return array_values(array_filter($markers, static fn (string $marker): bool => $marker !== '' && mb_stripos($text, $marker) !== false));
    }

    private function day(?string $date): ?string
    {
        if ($date === null) {
            return null;
        }

        $timestamp = strtotime($date);

        return $timestamp === false ? $date : gmdate('Y-m-d', $timestamp);
    }
}
