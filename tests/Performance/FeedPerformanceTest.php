<?php

declare(strict_types=1);

use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedItem;
use App\Infrastructure\Cache\FeedCodec;
use App\Infrastructure\Feed\FeedJsonWriter;
use App\Infrastructure\Feed\Rss2Writer;
use App\Infrastructure\Feed\SimpleJsonWriter;
use Tests\Support\FeedFixture;

/**
 * A feed at the hard item cap with long (≈ 60 KB) articles.
 */
function feedWithItems(int $count): Feed
{
    $base = FeedFixture::make();
    $paragraph = '<p>'.str_repeat('Lorem ipsum dolor sit amet, <a href="https://example.com/x">consectetur</a> adipiscing elit &amp; more. ', 20).'</p>';
    $items = [];

    foreach (range(1, $count) as $number) {
        $items[] = new FeedItem(
            title: 'Article '.$number,
            link: 'https://example.com/article-'.$number,
            content: str_repeat($paragraph, 25),
            excerpt: 'Excerpt '.$number,
            author: 'Author '.$number,
            date: new DateTimeImmutable('2026-01-02T03:04:05+00:00'),
            effectiveUrl: 'https://example.com/article-'.$number,
            language: 'en',
            type: 'article',
            categories: ['news'],
            enclosures: [],
            guid: 'https://example.com/article-'.$number,
        );
    }

    return new Feed(
        title: $base->title,
        description: $base->description,
        link: $base->link,
        image: $base->image,
        ttl: $base->ttl,
        selfUrl: $base->selfUrl,
        sourceUrl: $base->sourceUrl,
        items: $items,
    );
}

/**
 * @return array{bytes: int, memory: int, seconds: float}
 */
function measureSerialisation(callable $write): array
{
    gc_collect_cycles();
    memory_reset_peak_usage();
    $baseline = memory_get_usage(true);
    $started = hrtime(true);
    $output = $write();

    return [
        'bytes' => strlen($output),
        'memory' => memory_get_peak_usage(true) - $baseline,
        'seconds' => (hrtime(true) - $started) / 1e9,
    ];
}

it('serialises a 50-item feed under the memory and time ceiling', function (string $format): void {
    $feed = feedWithItems(50);

    $run = measureSerialisation(fn (): string => match ($format) {
        'rss' => new Rss2Writer()->write($feed),
        'feed json' => new FeedJsonWriter()->write($feed),
        'simple json' => new SimpleJsonWriter()->write($feed),
        default => new FeedCodec()->encode($feed),
    });

    expect($run['bytes'])->toBeGreaterThan($format === 'simple json' ? 50_000 : 1_000_000)
        ->and($run['memory'])->toBeLessThan(64 * 1024 * 1024)
        ->and($run['seconds'])->toBeLessThan(2.0);
})->with(['rss', 'feed json', 'simple json', 'cache codec']);
