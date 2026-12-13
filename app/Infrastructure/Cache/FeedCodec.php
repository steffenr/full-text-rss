<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use App\Domain\Feed\Enclosure;
use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedImage;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\MediaThumbnail;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;

/**
 * Feed <-> JSON for the cache. Plain data instead of PHP serialization, so
 * cached entries never unserialize objects (cache.serializable_classes stays
 * false) and a corrupt entry is simply a miss.
 */
final class FeedCodec
{
    public function encode(Feed $feed): string
    {
        return (string) json_encode([
            'title' => $feed->title,
            'description' => $feed->description,
            'link' => $feed->link,
            'image' => $feed->image instanceof FeedImage ? ['url' => $feed->image->url, 'title' => $feed->image->title, 'link' => $feed->image->link] : null,
            'ttl' => $feed->ttl,
            'self_url' => $feed->selfUrl,
            'source_url' => $feed->sourceUrl,
            'items' => array_map($this->encodeItem(...), array_values($feed->items)),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function decode(string $json): ?Feed
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! is_string($data['title'] ?? null) || ! is_array($data['items'] ?? null)) {
            return null;
        }

        try {
            $items = [];

            foreach ($data['items'] as $item) {
                $items[] = $this->decodeItem(is_array($item) ? $item : []);
            }

            $image = is_array($data['image'] ?? null) ? $data['image'] : null;

            return new Feed(
                title: $data['title'],
                description: $this->string($data, 'description') ?? '',
                link: $this->string($data, 'link'),
                image: $image !== null && is_string($image['url'] ?? null) ? new FeedImage($image['url'], $this->string($image, 'title'), $this->string($image, 'link')) : null,
                ttl: $this->int($data, 'ttl'),
                selfUrl: $this->string($data, 'self_url') ?? '',
                sourceUrl: $this->string($data, 'source_url') ?? '',
                items: $items,
            );
        } catch (CorruptEntry) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeItem(FeedItem $item): array
    {
        return [
            'title' => $item->title,
            'link' => $item->link,
            'content' => $item->content,
            'excerpt' => $item->excerpt,
            'author' => $item->author,
            'date' => $item->date?->format(DateTimeInterface::RFC3339_EXTENDED),
            'effective_url' => $item->effectiveUrl,
            'language' => $item->language,
            'type' => $item->type,
            'categories' => array_values($item->categories),
            'enclosures' => array_map(static fn (Enclosure $enclosure): array => ['url' => $enclosure->url, 'type' => $enclosure->type, 'length' => $enclosure->length], array_values($item->enclosures)),
            'guid' => $item->guid,
            'thumbnail' => $item->thumbnail instanceof MediaThumbnail ? ['url' => $item->thumbnail->url, 'width' => $item->thumbnail->width, 'height' => $item->thumbnail->height] : null,
            'open_graph' => $item->openGraph,
            'twitter_card' => $item->twitterCard,
        ];
    }

    /**
     * @param  array<mixed>  $item
     *
     * @throws CorruptEntry
     */
    private function decodeItem(array $item): FeedItem
    {
        $title = $this->string($item, 'title');
        $link = $this->string($item, 'link');
        $content = $item['content'] ?? null;

        if ($title === null || $link === null || ! is_string($content)) {
            throw new CorruptEntry;
        }

        $enclosures = [];

        foreach (is_array($item['enclosures'] ?? null) ? $item['enclosures'] : [] as $enclosure) {
            if (is_array($enclosure) && is_string($enclosure['url'] ?? null)) {
                $enclosures[] = new Enclosure($enclosure['url'], $this->string($enclosure, 'type'), $this->int($enclosure, 'length'));
            }
        }

        $thumbnail = is_array($item['thumbnail'] ?? null) ? $item['thumbnail'] : null;

        return new FeedItem(
            title: $title,
            link: $link,
            content: $content,
            excerpt: $this->string($item, 'excerpt'),
            author: $this->string($item, 'author'),
            date: $this->date($this->string($item, 'date')),
            effectiveUrl: $this->string($item, 'effective_url'),
            language: $this->string($item, 'language'),
            type: $this->string($item, 'type'),
            categories: array_values(array_filter(is_array($item['categories'] ?? null) ? $item['categories'] : [], is_string(...))),
            enclosures: $enclosures,
            guid: $this->string($item, 'guid'),
            thumbnail: $thumbnail !== null && is_string($thumbnail['url'] ?? null)
                ? new MediaThumbnail($thumbnail['url'], $this->int($thumbnail, 'width'), $this->int($thumbnail, 'height'))
                : null,
            openGraph: $this->stringMap($item['open_graph'] ?? null),
            twitterCard: $this->stringMap($item['twitter_card'] ?? null),
        );
    }

    /**
     * @return array<string, ?string>
     */
    private function stringMap(mixed $value): array
    {
        $map = [];

        foreach (is_array($value) ? $value : [] as $key => $entry) {
            if (is_string($key) && (is_string($entry) || $entry === null)) {
                $map[$key] = $entry;
            }
        }

        return $map;
    }

    /**
     * @throws CorruptEntry
     */
    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            throw new CorruptEntry;
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    private function string(array $data, string $key): ?string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : null;
    }

    /**
     * @param  array<mixed>  $data
     */
    private function int(array $data, string $key): ?int
    {
        return is_int($data[$key] ?? null) ? $data[$key] : null;
    }
}
