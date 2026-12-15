<?php

declare(strict_types=1);

use App\Domain\Feed\Enclosure;
use App\Domain\Feed\FeedParseFailed;
use App\Domain\Feed\ParsedFeed;
use App\Domain\Http\FetchedPage;
use App\Domain\Url\Url;
use App\Infrastructure\Feed\LaminasFeedReader;

function pageFrom(string $path, string $url = 'https://feeds.example.com/feed.xml'): FetchedPage
{
    $location = Url::fromString($url);

    return new FetchedPage($location, $location, 200, [], (string) file_get_contents($path), 'application/xml');
}

function feedFixture(string $file): string
{
    return __DIR__.'/../../../Fixtures/feeds/'.$file;
}

it('reads rss, atom and rdf', function (string $file): void {
    $feed = new LaminasFeedReader()->read(pageFrom(feedFixture($file)));

    expect($feed->items)->not->toBeEmpty()
        ->and($feed->items[0]->title)->toBeString();
})->with(['rss2.feed', 'atom.feed', 'rdf.feed']);

it('drops entries without a permalink and skips malformed entries', function (): void {
    $feed = new LaminasFeedReader()->read(pageFrom(feedFixture('no-links.feed')));

    expect($feed->items)->toHaveCount(1)
        ->and($feed->items[0]->permalink)->toContain('valid')
        ->and($feed->items[0]->date)->toBeNull();
});

it('never returns more than the hard cap', function (): void {
    $feed = new LaminasFeedReader()->read(pageFrom(feedFixture('huge.feed')));

    expect($feed->items)->toHaveCount(50);
});

it('honours a lower configured cap', function (): void {
    $feed = new LaminasFeedReader(maxItems: 7)->read(pageFrom(feedFixture('huge.feed')));

    expect($feed->items)->toHaveCount(7)
        ->and($feed->items[6]->permalink)->toBe('https://huge.example.com/items/7');
});

it('maps rss channel and item fields', function (): void {
    $feed = new LaminasFeedReader()->read(pageFrom(feedFixture('rss2.feed')));
    $item = $feed->items[0];

    expect($feed->title)->toBe('Example News')
        ->and($feed->description)->toBe('All the news')
        ->and($feed->link)->toBe('https://news.example.com/')
        ->and($feed->imageUrl)->toBe('https://news.example.com/logo.png')
        ->and($feed->ttl)->toBe(30)
        ->and($item->title)->toBe('First story')
        ->and($item->permalink)->toBe('https://news.example.com/2026/first')
        ->and($item->description)->toBe('Short summary')
        ->and($item->content)->toBe('<p>Full body</p>')
        ->and($item->author)->toBe('Ada Lovelace')
        ->and($item->date?->format(DATE_ATOM))->toBe('2026-01-02T03:04:05+00:00')
        ->and($item->categories)->toBe(['Science', 'History'])
        ->and(array_map(fn (Enclosure $e): string => $e->url, $item->enclosures))
        ->toBe(['https://news.example.com/a.mp3', 'https://news.example.com/b.jpg'])
        ->and($item->enclosures[0]->type)->toBe('audio/mpeg')
        ->and($item->enclosures[0]->length)->toBe(1234);
});

it('resolves relative permalinks against the effective url', function (): void {
    $feed = new LaminasFeedReader()->read(pageFrom(feedFixture('rss2.feed'), 'https://news.example.com/feeds/all.xml'));

    expect($feed->items[1]->permalink)->toBe('https://news.example.com/2026/second');
});

it('uses the atom alternate link and author', function (): void {
    $item = new LaminasFeedReader()->read(pageFrom(feedFixture('atom.feed')))->items[0];

    expect($item->permalink)->toBe('https://blog.example.org/posts/1')
        ->and($item->author)->toBe('Grace Hopper')
        ->and($item->content)->toContain('Atom body')
        ->and($item->categories)->toBe(['Computing']);
});

it('reads rdf dc fields', function (): void {
    $item = new LaminasFeedReader()->read(pageFrom(feedFixture('rdf.feed')))->items[0];

    expect($item->permalink)->toBe('https://rdf.example.net/items/1')
        ->and($item->author)->toBe('Alan Turing')
        ->and($item->date?->format('Y-m-d'))->toBe('2026-01-02');
});

it('throws a typed exception for unparseable xml', function (string $body): void {
    $location = Url::fromString('https://feeds.example.com/feed.xml');
    $page = new FetchedPage($location, $location, 200, [], $body, 'application/xml');

    expect(fn (): ParsedFeed => new LaminasFeedReader()->read($page))->toThrow(FeedParseFailed::class);
})->with([
    'malformed' => [(string) file_get_contents(__DIR__.'/../../../Fixtures/feeds/malformed.feed')],
    'empty' => [''],
    'html' => ['<html><body>not a feed</body></html>'],
]);

it('reads feeds that declare a doctype without loading it', function (): void {
    $feed = new LaminasFeedReader()->read(pageFrom(feedFixture('rss091-doctype.feed')));

    expect($feed->title)->toBe('Old School Feed')
        ->and($feed->items)->toHaveCount(1)
        ->and($feed->items[0]->title)->toBe('Doctype Item');
});

it('refuses doctypes that declare entities', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'feed');
    file_put_contents($path, '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><rss version="2.0"><channel><title>&xxe;</title><item><title>x</title><link>https://a.example/x</link></item></channel></rss>');

    expect(fn (): ParsedFeed => new LaminasFeedReader()->read(pageFrom($path)))->toThrow(FeedParseFailed::class);
});
