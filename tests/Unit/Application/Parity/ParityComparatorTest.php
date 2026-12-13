<?php

declare(strict_types=1);

use App\Application\Parity\ParityComparator;
use App\Application\Parity\ParityExpectation;
use App\Domain\Extraction\ExtractionResult;

function parityExpectation(?string $title = null, ?string $author = null, ?string $date = null, ?string $language = null, string $text = 'alpha beta', array $markers = [], float $minRecall = 0.85): ParityExpectation
{
    return new ParityExpectation('https://x.test/a', $title, $author, $date, $language, $text, $markers, $minRecall);
}

function parityResult(string $title = '', ?string $author = null, ?string $date = null, ?string $language = null, string $text = 'alpha beta', bool $success = true): ExtractionResult
{
    return new ExtractionResult(
        success: $success,
        title: $title,
        bodyHtml: $text === '' ? '' : '<p>'.$text.'</p>',
        author: $author,
        date: $date === null ? null : new DateTimeImmutable($date),
        language: $language,
        canonicalUrl: null,
        openGraph: [],
        twitterCard: [],
        nativeAd: false,
        wordCount: str_word_count($text),
        nextPageUrl: null,
        debug: [],
    );
}

it('computes token recall ignoring order and case', function (): void {
    $comparator = new ParityComparator;

    expect($comparator->recall(['alpha', 'beta', 'gamma'], ['gamma', 'alpha', 'extra']))->toBe(0.6667)
        ->and($comparator->missing(['alpha', 'beta'], ['beta']))->toBe(['alpha']);
});

it('tokenises html into lowercase unique word tokens', function (): void {
    expect(new ParityComparator()->tokens('<p>Hello, <b>WORLD</b>!</p> hello Grüße 42'))->toBe(['hello', 'world', 'grüße', '42']);
});

it('reports boilerplate markers case-insensitively and metadata mismatches', function (): void {
    $report = new ParityComparator()->compare(
        parityExpectation(title: 'T', author: 'A', text: 'subscribe to our newsletter today', markers: ['Subscribe to our newsletter', 'Related articles']),
        parityResult(title: 'T', author: 'B', text: 'subscribe to our newsletter today'),
    );

    expect($report->passed)->toBeFalse()
        ->and($report->metadataMismatches)->toBe(['author' => ['expected' => 'A', 'actual' => 'B']])
        ->and($report->boilerplateViolations)->toBe(['Subscribe to our newsletter']);
});

it('passes at the 0.85 threshold', function (): void {
    $report = new ParityComparator()->compare(
        parityExpectation(text: 'one two three four five six seven'),
        parityResult(text: 'one two three four six seven'),
    );

    expect($report->recall)->toBeGreaterThanOrEqual(0.85)
        ->and($report->missingTokens)->toBe(['five'])
        ->and($report->passed)->toBeTrue();
});

it('fails below the configured recall', function (): void {
    $report = new ParityComparator()->compare(parityExpectation(text: 'one two three four'), parityResult(text: 'one two'));

    expect($report->passed)->toBeFalse()->and($report->recall)->toBe(0.5);
});

it('compares dates by day and skips null expectations', function (): void {
    $report = new ParityComparator()->compare(
        parityExpectation(date: '2026-03-04'),
        parityResult(date: '2026-03-04T22:15:00+00:00', language: 'de'),
    );

    expect($report->metadataMismatches)->toBe([])->and($report->passed)->toBeTrue();
});

it('fails an empty body', function (): void {
    $report = new ParityComparator()->compare(parityExpectation(text: ''), parityResult(text: '', success: false));

    expect($report->passed)->toBeFalse()->and($report->summary())->toContain('empty body');
});

it('summarises a report', function (): void {
    $report = new ParityComparator()->compare(parityExpectation(title: 'Expected', text: 'one two'), parityResult(title: 'Other', text: 'one'));

    expect($report->summary())->toContain('recall 0.5')
        ->toContain('missing: two')
        ->toContain('title: expected "Expected", got "Other"');
});

it('loads an expectation from json with defaults', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'parity');
    file_put_contents($path, json_encode(['url' => 'https://x.test/a', 'title' => 'T', 'expected_text' => 'body text']));

    $expectation = ParityExpectation::fromFile($path);
    unlink($path);

    expect($expectation->url)->toBe('https://x.test/a')
        ->and($expectation->title)->toBe('T')
        ->and($expectation->author)->toBeNull()
        ->and($expectation->boilerplateMarkers)->toBe([])
        ->and($expectation->minRecall)->toBe(0.85);
});

it('rejects an expectation file without url', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'parity');
    file_put_contents($path, '{"title": "T"}');

    expect(fn (): ParityExpectation => ParityExpectation::fromFile($path))->toThrow(InvalidArgumentException::class);
    unlink($path);
});
