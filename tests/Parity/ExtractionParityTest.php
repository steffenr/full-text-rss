<?php

declare(strict_types=1);

use App\Application\Parity\ParityComparator;
use App\Application\Parity\ParityExpectation;
use App\Domain\Extraction\ArticleExtractor;
use App\Domain\Extraction\ExtractionOptions;
use App\Domain\Extraction\LinkMode;
use App\Domain\Http\FetchedPage;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;

/**
 * @return array<string, array{string}>
 */
function parityFixtureDirs(): array
{
    $dirs = glob(__DIR__.'/../Fixtures/parity/*', GLOB_ONLYDIR) ?: [];
    $dirs = array_filter($dirs, static fn (string $dir): bool => is_file($dir.'/expectations.json') && is_file($dir.'/page.html'));

    return array_combine(array_map(basename(...), $dirs), array_map(static fn (string $dir): array => [$dir], $dirs));
}

if (parityFixtureDirs() !== []) {
    it('meets the extraction gate', function (string $dir): void {
        $expectation = ParityExpectation::fromFile($dir.'/expectations.json');
        $page = FetchedPage::fromHtml((string) file_get_contents($dir.'/page.html'), Url::fromUserInput($expectation->url));
        $result = app(ArticleExtractor::class)->extract($page, SitePattern::empty(), new ExtractionOptions(LinkMode::Preserve, true, false));
        $report = new ParityComparator()->compare($expectation, $result);

        expect($report->passed)->toBeTrue($report->summary());
    })->with(parityFixtureDirs());
}

it('has captured parity fixtures', function (): void {
    if (parityFixtureDirs() === []) {
        $this->markTestSkipped('No parity fixtures captured yet: run ftr:parity:capture against the legacy oracle (see README).');
    }

    expect(count(parityFixtureDirs()))->toBeGreaterThanOrEqual(12);
});
