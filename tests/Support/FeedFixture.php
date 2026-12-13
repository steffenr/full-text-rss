<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Feed\Enclosure;
use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedImage;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\MediaThumbnail;
use DateTimeImmutable;

/**
 * Shared, fully fixed feed for serializer golden files. Every value is chosen
 * to exercise one branch (optional fields present, categories repeated, media
 * both ways) and never changes without regenerating the goldens.
 */
final class FeedFixture
{
    public static function make(): Feed
    {
        return new Feed(
            title: 'Example Feed',
            description: 'A feed used by serializer tests',
            link: 'https://example.com/',
            image: new FeedImage(
                url: 'https://example.com/logo.png',
                title: 'Example Feed',
                link: 'https://example.com/',
            ),
            ttl: 600,
            selfUrl: 'https://ftr.test/makefulltextfeed.php?url=https%3A%2F%2Fexample.com%2Ffeed',
            sourceUrl: 'https://example.com/feed',
            items: [
                new FeedItem(
                    title: 'First Article',
                    link: 'https://example.com/first',
                    content: '<p>Hello <strong>world</strong>.</p>',
                    excerpt: 'Hello world.',
                    author: 'Jane Doe',
                    date: new DateTimeImmutable('2026-01-02T03:04:05+00:00'),
                    effectiveUrl: 'https://example.com/first',
                    language: 'en',
                    type: 'article',
                    categories: ['news', 'tech'],
                    enclosures: [new Enclosure('https://example.com/a.mp3', 'audio/mpeg', 12345)],
                    guid: 'https://example.com/first',
                    thumbnail: new MediaThumbnail('https://example.com/thumb.jpg', 120, 90),
                ),
            ],
        );
    }
}
