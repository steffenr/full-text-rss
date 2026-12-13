<?php

declare(strict_types=1);

use App\Domain\Feed\Feed;
use App\Infrastructure\Feed\FeedJsonWriter;
use App\Infrastructure\Feed\Rss2Writer;
use App\Infrastructure\Feed\SimpleJsonWriter;
use Tests\Support\FeedFixture;

function fixtureFeed(): Feed
{
    return FeedFixture::make();
}

it('writes rss2 with content and dc namespaces', function (): void {
    $xml = new Rss2Writer('css/feed.xsl')->write(fixtureFeed());

    expect($xml)->toContain('<rss version="2.0"')
        ->toContain('xmlns:content="http://purl.org/rss/1.0/modules/content/"')
        ->toContain('<?xml-stylesheet type="text/xsl" href="css/feed.xsl"?>')
        ->toContain('<content:encoded>')
        ->toContain('<dc:identifier>')
        ->toContain('<dc:language>en</dc:language>');

    expect($xml)->toBe(file_get_contents(__DIR__.'/../../../Golden/feed.rss.xml'));
});

it('writes feed json as an rss tree and simple json as a flat object', function (): void {
    expect((new FeedJsonWriter)->write(fixtureFeed()))
        ->toBe(file_get_contents(__DIR__.'/../../../Golden/feed.json'));
    expect((new SimpleJsonWriter)->write(fixtureFeed()))
        ->toBe(file_get_contents(__DIR__.'/../../../Golden/simple.json'));
});

it('keeps repeated items as a list in feed json', function (): void {
    $feed = fixtureFeed();
    $twoItems = new Feed(
        title: $feed->title,
        description: $feed->description,
        link: $feed->link,
        image: $feed->image,
        ttl: $feed->ttl,
        selfUrl: $feed->selfUrl,
        sourceUrl: $feed->sourceUrl,
        items: [$feed->items[0], $feed->items[0]],
    );

    $decoded = json_decode((new FeedJsonWriter)->write($twoItems), true, 512, JSON_THROW_ON_ERROR);

    expect($decoded['rss']['channel']['item'])->toBeArray()->toHaveCount(2);
});
