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
use App\Infrastructure\Patterns\PatternFileParser;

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

function sitePattern(string $name): SitePattern
{
    return new PatternFileParser()->parse((string) file_get_contents(__DIR__.'/../../../Fixtures/patterns/'.$name));
}

it('applies find and replace before parsing', function (): void {
    $result = app(Extractor::class)->extract(pageFromHtml(htmlFixture('patterned.html')), sitePattern('site.txt'), defaultOptions());

    expect($result->bodyHtml)->toContain('Swapped in by find and replace')->not->toContain('PLACEHOLDER');
});

it('prefers pattern fields over page metadata', function (): void {
    $result = app(Extractor::class)->extract(pageFromHtml(htmlFixture('patterned.html')), sitePattern('site.txt'), defaultOptions());

    expect($result->success)->toBeTrue()
        ->and($result->title)->toBe('Pattern Title')
        ->and($result->author)->toBe('Grace Hopper')
        ->and($result->date?->format('Y-m-d'))->toBe('2026-03-04')
        ->and($result->nextPageUrl)->toBe('https://x.test/a?page=2')
        ->and($result->nativeAd)->toBeTrue()
        ->and($result->bodyHtml)->not->toContain('Fallback article text');
});

it('does not autodetect when the pattern disables it', function (): void {
    $result = app(Extractor::class)->extract(pageFromHtml(htmlFixture('patterned.html')), sitePattern('no-autodetect.txt'), defaultOptions());

    expect($result->success)->toBeFalse()->and($result->debug)->toContain('autodetect disabled by pattern');
});

it('falls back to autodetection when the pattern body is missing', function (): void {
    $pattern = new SitePattern(body: ['//div[@id="does-not-exist"]']);
    $result = app(Extractor::class)->extract(pageFromHtml(htmlFixture('patterned.html')), $pattern, defaultOptions());

    expect($result->success)->toBeTrue()->and($result->bodyHtml)->not->toBe('');
});

it('applies global strip rules to autodetected content', function (): void {
    $html = '<article><p>Lead paragraph, long enough to be the article body, with commas, and words.</p><p class="newsletter-box">Sign up now</p></article>';
    $result = app(Extractor::class)->extract(pageFromHtml($html), new SitePattern(strip: ['//p[@class="newsletter-box"]']), defaultOptions());

    expect($result->bodyHtml)->toContain('Lead paragraph')->not->toContain('Sign up now');
});

it('inserts the detected image when the body has none', function (): void {
    $html = '<head><meta property="og:image" content="/og.jpg"></head><article><p>Lead paragraph, long enough to be the article body, with commas, and words.</p></article>';

    $inserted = app(Extractor::class)->extract(pageFromHtml($html), SitePattern::empty(), defaultOptions());
    $disabled = app(Extractor::class)->extract(pageFromHtml($html), new SitePattern(insertDetectedImage: false), defaultOptions());

    expect($inserted->bodyHtml)->toStartWith('<img src="https://x.test/og.jpg"')
        ->and($disabled->bodyHtml)->not->toContain('<img');
});

it('honours prune: no from the pattern', function (): void {
    $html = '<div id="main"><p>Lead paragraph with words.</p><div class="related"><p>Related but wanted.</p></div></div>';
    $result = app(Extractor::class)->extract(pageFromHtml($html), new SitePattern(body: ['//div[@id="main"]'], prune: false), defaultOptions());

    expect($result->bodyHtml)->toContain('Related but wanted.');
});
