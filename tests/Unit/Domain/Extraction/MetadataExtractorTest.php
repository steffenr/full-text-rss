<?php

declare(strict_types=1);

use App\Domain\Article\ArticleMetadata;
use App\Domain\Extraction\MetadataExtractor;
use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;

function metadataOf(string $html, string $url = 'https://x.test/a'): ArticleMetadata
{
    return new MetadataExtractor()->extract(HtmlDocument::fromHtml($html), Url::fromUserInput($url));
}

it('prefers json-ld, then og, then meta for metadata', function (): void {
    $meta = metadataOf((string) file_get_contents(__DIR__.'/../../../Fixtures/html/metadata.html'));

    expect($meta->title)->toBe('JSON-LD Title')
        ->and($meta->author)->toBe('Ada Lovelace')
        ->and($meta->date?->format('Y-m-d'))->toBe('2026-02-03')
        ->and($meta->language)->toBe('en');
});

it('falls back through the title sources', function (string $head, string $body, ?string $expected): void {
    expect(metadataOf("<html><head>{$head}</head><body>{$body}</body></html>")->title)->toBe($expected);
})->with([
    'og' => ['<meta property="og:title" content="OG"><meta name="twitter:title" content="TW"><title>T</title>', '<h1>H</h1>', 'OG'],
    'twitter' => ['<meta name="twitter:title" content="TW"><title>T</title>', '<h1>H</h1>', 'TW'],
    'h1' => ['<title>T</title>', '<h1> H &amp; more </h1>', 'H & more'],
    'title' => ['<title>T</title>', '<p>x</p>', 'T'],
    'none' => ['', '<p>x</p>', null],
]);

it('falls back through the author sources', function (string $html, ?string $expected): void {
    expect(metadataOf($html)->author)->toBe($expected);
})->with([
    'meta' => ['<meta name="author" content=" Meta Author "><p class="byline">By Other</p>', 'Meta Author'],
    'byline class' => ['<p class="post byline">By Grace Hopper</p>', 'Grace Hopper'],
    'rel author' => ['<a rel="author" href="/u/1">Alan Turing</a>', 'Alan Turing'],
    'itemprop' => ['<span itemprop="author">Katherine Johnson</span>', 'Katherine Johnson'],
    'none' => ['<p>x</p>', null],
]);

it('joins multiple json-ld authors', function (): void {
    $html = '<script type="application/ld+json">{"@type":"Article","author":[{"name":"A"},{"name":"B"},"C"]}</script>';

    expect(metadataOf($html)->author)->toBe('A, B, C');
});

it('falls back through the date sources', function (string $html, ?string $expected): void {
    expect(metadataOf($html)->date?->format('Y-m-d'))->toBe($expected);
})->with([
    'time' => ['<meta property="article:published_time" content="2020-01-01"><time datetime="2021-05-06T07:08:09Z">x</time>', '2021-05-06'],
    'meta' => ['<meta property="article:published_time" content="2020-01-02T00:00:00Z">', '2020-01-02'],
    'invalid' => ['<time datetime="not a date">x</time>', null],
]);

it('falls back through the language sources', function (string $html, ?string $expected): void {
    expect(metadataOf($html)->language)->toBe($expected);
})->with([
    'meta' => ['<html><head><meta http-equiv="content-language" content="fr"></head><body></body></html>', 'fr'],
    'og locale' => ['<html><head><meta property="og:locale" content="de_DE"></head><body></body></html>', 'de-DE'],
    'none' => ['<p>x</p>', null],
]);

it('collects open graph and twitter maps with every key present', function (): void {
    $meta = metadataOf((string) file_get_contents(__DIR__.'/../../../Fixtures/html/metadata.html'));

    expect($meta->openGraph)->toBe([
        'og_title' => 'OG Title',
        'og_description' => 'OG description',
        'og_image' => 'https://x.test/og.jpg',
        'og_url' => 'https://x.test/a',
        'og_site_name' => 'X Test',
        'og_type' => 'article',
    ])->and($meta->twitterCard)->toBe([
        'twitter_card' => 'summary_large_image',
        'twitter_title' => 'Twitter Title',
        'twitter_description' => null,
        'twitter_image' => null,
        'twitter_site' => '@xtest',
        'twitter_creator' => '@ada',
    ]);
});

it('absolutises the canonical url', function (): void {
    $meta = metadataOf((string) file_get_contents(__DIR__.'/../../../Fixtures/html/metadata.html'), 'https://x.test/a/b');

    expect($meta->canonicalUrl)->toBe('https://x.test/articles/canonical-slug');
});

it('absolutises a relative og image', function (): void {
    expect(metadataOf('<meta property="og:image" content="/img/x.png">')->openGraph['og_image'])
        ->toBe('https://x.test/img/x.png');
});

it('drops a trailing site name from page titles', function (string $head, string $expected): void {
    expect(metadataOf("<html><head>{$head}</head><body><p>x</p></body></html>")->title)->toBe($expected);
})->with([
    'pipe' => ['<title>PEP 20 – The Zen of Python | peps.python.org</title>', 'PEP 20 – The Zen of Python'],
    'hyphen' => ['<meta property="og:title" content="Go Slices: usage and internals - The Go Programming Language">', 'Go Slices: usage and internals'],
    'em dash' => ['<meta name="twitter:title" content="Why caching matters for small sites — Example Weekly">', 'Why caching matters for small sites'],
    'raquo' => ['<title>Release notes for version two » Docs</title>', 'Release notes for version two'],
    'only the last segment' => ['<title>Rust 1.0 - the road so far - Rust Blog</title>', 'Rust 1.0 - the road so far'],
    'too short a remainder' => ['<title>Home | Example</title>', 'Home | Example'],
    'four words stay whole' => ['<title>Go maps in action - The Go Programming Language</title>', 'Go maps in action - The Go Programming Language'],
    'mdn style stays whole' => ['<title>HTTP caching - HTTP | MDN</title>', 'HTTP caching - HTTP | MDN'],
    'long tail is kept' => ['<title>Breaking news - the city council votes on the new budget tonight</title>', 'Breaking news - the city council votes on the new budget tonight'],
    'no separator' => ['<title>A plain title</title>', 'A plain title'],
    'hyphenated word' => ['<title>Just-in-time compilers explained simply</title>', 'Just-in-time compilers explained simply'],
]);

it('keeps json-ld headlines untouched', function (): void {
    $html = '<html><head><script type="application/ld+json">{"@type":"NewsArticle","headline":"Markets rally - analysts react | live"}</script></head><body><p>x</p></body></html>';

    expect(metadataOf($html)->title)->toBe('Markets rally - analysts react | live');
});
