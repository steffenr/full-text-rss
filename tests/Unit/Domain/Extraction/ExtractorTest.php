<?php

declare(strict_types=1);

use App\Domain\Extraction\ArticleExtractor;
use App\Domain\Extraction\ExtractionOptions;
use App\Domain\Extraction\Extractor;
use App\Domain\Extraction\LinkMode;
use App\Domain\Extraction\ParserName;
use App\Domain\Http\FetchedPage;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;

function pageFromHtml(string $html, string $url = 'https://x.test/a'): FetchedPage
{
    return FetchedPage::fromHtml($html, Url::fromUserInput($url));
}

function defaultOptions(): ExtractionOptions
{
    return new ExtractionOptions(LinkMode::Preserve, true, false);
}

it('returns a failed result when no body candidate exists', function (): void {
    $result = app(Extractor::class)->extract(pageFromHtml('<html><body></body></html>'), SitePattern::empty(), defaultOptions());

    expect($result->success)->toBeFalse()
        ->and($result->bodyHtml)->toBe('')
        ->and($result->wordCount)->toBe(0);
});

it('extracts metadata and a body from a simple page', function (string $parser): void {
    $html = '<html lang="en"><head><title>Hello</title></head><body><p>Some article text here.</p></body></html>';
    $options = new ExtractionOptions(LinkMode::Preserve, true, false, ParserName::from($parser));

    $result = app(Extractor::class)->extract(pageFromHtml($html), SitePattern::empty(), $options);

    expect($result->success)->toBeTrue()
        ->and($result->title)->toBe('Hello')
        ->and($result->bodyHtml)->toContain('Some article text here.')
        ->and($result->language)->toBe('en')
        ->and($result->wordCount)->toBe(4)
        ->and($result->nativeAd)->toBeFalse()
        ->and($result->nextPageUrl)->toBeNull();
})->with(['html5php', 'libxml']);

it('uses the pattern parser when the options do not choose one', function (): void {
    $result = app(Extractor::class)->extract(
        pageFromHtml('<p>Text</p>'),
        new SitePattern(parser: ParserName::Libxml),
        defaultOptions(),
    );

    expect($result->debug)->toContain('parser: libxml');
});

it('exposes the metadata maps on the result', function (): void {
    $html = '<meta property="og:title" content="OG"><link rel="canonical" href="/c"><p>Text body</p>';
    $result = app(Extractor::class)->extract(pageFromHtml($html), SitePattern::empty(), defaultOptions());

    expect($result->openGraph['og_title'])->toBe('OG')
        ->and($result->twitterCard)->toHaveKey('twitter_card')
        ->and($result->canonicalUrl)->toBe('https://x.test/c');
});

it('is the bound article extractor', function (): void {
    expect(app(ArticleExtractor::class))->toBeInstanceOf(Extractor::class);
});

it('auto-detects the article body', function (): void {
    $result = app(Extractor::class)->extract(pageFromHtml(htmlFixture('nav-heavy.html')), SitePattern::empty(), defaultOptions());

    expect($result->success)->toBeTrue()
        ->and($result->bodyHtml)->toContain('riverside park')
        ->not->toContain('Most read')
        ->not->toContain('Privacy');
});

it('cleans the body and absolutises images and links', function (): void {
    $html = '<article><p>Lead paragraph, long enough to be the article body, with commas, and words.</p>'
        .'<script>evil()</script><p>See <a href="/more">more</a>.</p><img src="pic.jpg" alt="p"></article>';

    $result = app(Extractor::class)->extract(pageFromHtml($html, 'https://x.test/dir/a'), SitePattern::empty(), defaultOptions());

    expect($result->bodyHtml)->not->toContain('evil()')
        ->toContain('href="https://x.test/more"')
        ->toContain('src="https://x.test/dir/pic.jpg"');
});

it('honours the images and links options', function (): void {
    $html = '<article><p>Lead paragraph, long enough to be the article body, with commas, and words.</p>'
        .'<p>See <a href="/more">more</a>.</p><img src="pic.jpg" alt="p"></article>';
    $options = new ExtractionOptions(LinkMode::Remove, false, false);

    $result = app(Extractor::class)->extract(pageFromHtml($html), SitePattern::empty(), $options);

    expect($result->bodyHtml)->not->toContain('<img')->not->toContain('<a ')->toContain('See more.');
});
