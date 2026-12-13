<?php

declare(strict_types=1);

use App\Domain\Extraction\ExtractionOptions;
use App\Domain\Extraction\Extractor;
use App\Domain\Extraction\LinkMode;
use App\Domain\Extraction\MultiPageAssembler;
use App\Domain\Http\FetchedPage;
use App\Domain\Http\FetchFailure;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;

function articlePage(string $url, string $text, ?string $next = null, ?string $single = null): FetchedPage
{
    $links = ($next !== null ? '<a rel="next" href="'.$next.'">Next</a>' : '')
        .($single !== null ? '<a class="print" href="'.$single.'">Print</a>' : '');

    return FetchedPage::fromHtml(
        '<html><head><title>Title of '.$url.'</title></head><body><div id="c"><p>'.$text.'</p></div>'.$links.'</body></html>',
        Url::fromUserInput($url),
    );
}

function pagedPattern(): SitePattern
{
    return new SitePattern(
        body: ['//div[@id="c"]'],
        nextPageLink: ['//a[@rel="next"]'],
        singlePageLink: ['//a[@class="print"]'],
    );
}

function assembler(int $maxPages = 3): MultiPageAssembler
{
    return new MultiPageAssembler(new Extractor, $maxPages);
}

function pagedOptions(): ExtractionOptions
{
    return new ExtractionOptions(LinkMode::Preserve, true, false);
}

it('replaces the body with single_page_link content', function (): void {
    $fetched = [];
    $result = assembler()->assemble(
        articlePage('https://x.test/a', 'Teaser only', single: '/a/print'),
        pagedPattern(),
        pagedOptions(),
        function (Url $url) use (&$fetched): FetchedPage {
            $fetched[] = (string) $url;

            return articlePage((string) $url, 'Full article body');
        },
    );

    expect($fetched)->toBe(['https://x.test/a/print'])
        ->and($result->bodyHtml)->toContain('Full article body')
        ->not->toContain('Teaser only');
});

it('keeps the first page when the single page fails', function (): void {
    $result = assembler()->assemble(
        articlePage('https://x.test/a', 'Teaser only', single: '/a/print'),
        pagedPattern(),
        pagedOptions(),
        fn (): FetchFailure => new FetchFailure('timeout'),
    );

    expect($result->success)->toBeTrue()->and($result->bodyHtml)->toContain('Teaser only');
});

it('follows next pages up to the cap', function (): void {
    $fetched = [];
    $result = assembler(3)->assemble(
        articlePage('https://x.test/p1', 'part 1', next: '/p2'),
        pagedPattern(),
        pagedOptions(),
        function (Url $url) use (&$fetched): FetchedPage {
            $fetched[] = (string) $url;
            $number = (int) substr($url->path, 2);

            return articlePage((string) $url, 'part '.$number, next: '/p'.($number + 1));
        },
    );

    expect($fetched)->toBe(['https://x.test/p2', 'https://x.test/p3'])
        ->and($result->bodyHtml)->toContain('part 1')->toContain('part 2')->toContain('part 3')
        ->not->toContain('part 4')
        ->and($result->nextPageUrl)->toBeNull();
});

it('stops on loops', function (): void {
    $fetched = [];
    $result = assembler(5)->assemble(
        articlePage('https://x.test/p1', 'part 1', next: '/p2'),
        pagedPattern(),
        pagedOptions(),
        function (Url $url) use (&$fetched): FetchedPage {
            $fetched[] = (string) $url;

            return articlePage((string) $url, 'part 2', next: '/p1');
        },
    );

    expect($fetched)->toBe(['https://x.test/p2'])
        ->and(substr_count($result->bodyHtml, 'part 2'))->toBe(1);
});

it('keeps the partial result when a later page fails', function (): void {
    $result = assembler()->assemble(
        articlePage('https://x.test/p1', 'part 1', next: '/p2'),
        pagedPattern(),
        pagedOptions(),
        fn (): FetchFailure => new FetchFailure('timeout'),
    );

    expect($result->success)->toBeTrue()
        ->and($result->bodyHtml)->toContain('part 1')
        ->and($result->debug)->toContain('next page failed: timeout');
});

it('keeps first-page metadata and sums word counts', function (): void {
    $result = assembler()->assemble(
        articlePage('https://x.test/p1', 'one two three', next: '/p2'),
        pagedPattern(),
        pagedOptions(),
        fn (Url $url): FetchedPage => articlePage((string) $url, 'four five'),
    );

    expect($result->title)->toBe('Title of https://x.test/p1')
        ->and($result->wordCount)->toBe(5);
});

it('returns the first result untouched when the first page fails', function (): void {
    $called = false;
    $result = assembler()->assemble(
        FetchedPage::fromHtml('<html><body></body></html>', Url::fromUserInput('https://x.test/empty')),
        pagedPattern(),
        pagedOptions(),
        function () use (&$called): FetchFailure {
            $called = true;

            return new FetchFailure('network');
        },
    );

    expect($result->success)->toBeFalse()->and($called)->toBeFalse();
});

it('is bound with the configured page cap', function (): void {
    config(['security.max_pages' => 2]);

    expect(app(MultiPageAssembler::class))->toBeInstanceOf(MultiPageAssembler::class)
        ->and(app(MultiPageAssembler::class)->maxPages)->toBe(2);
});
