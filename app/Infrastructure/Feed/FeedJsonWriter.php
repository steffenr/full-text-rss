<?php

declare(strict_types=1);

namespace App\Infrastructure\Feed;

use App\Domain\Feed\Enclosure;
use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\FeedWriter;
use App\Domain\Feed\MediaThumbnail;
use DateTimeImmutable;
use DateTimeZone;

/**
 * `format=json` is the RSS tree rendered as JSON, not a different model. Keys
 * mirror the XML element names (attributes under "@attributes", text under
 * "@value"), and a single item collapses to an object the way the legacy
 * XML-to-JSON conversion did.
 */
final readonly class FeedJsonWriter implements FeedWriter
{
    public function write(Feed $feed): string
    {
        $channel = [
            'title' => $feed->title,
            'link' => $feed->link ?? $feed->sourceUrl,
            'description' => $feed->description,
        ];

        if ($feed->ttl !== null) {
            $channel['ttl'] = (string) $feed->ttl;
        }

        $channel['atom:link'] = [
            '@attributes' => [
                'rel' => 'self',
                'href' => $feed->selfUrl,
                'type' => 'application/rss+xml',
            ],
        ];

        if ($feed->image !== null) {
            $image = [
                'url' => $feed->image->url,
                'title' => $feed->image->title ?? $feed->title,
            ];

            if ($feed->image->link !== null) {
                $image['link'] = $feed->image->link;
            }

            $channel['image'] = $image;
        }

        $items = array_map($this->item(...), $feed->items);

        if (count($items) === 1) {
            $channel['item'] = $items[0];
        } elseif ($items !== []) {
            $channel['item'] = $items;
        }

        return json_encode(
            ['rss' => ['@attributes' => ['version' => '2.0'], 'channel' => $channel]],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function item(FeedItem $item): array
    {
        $entry = [
            'title' => $item->title,
            'link' => $item->link,
        ];

        if ($item->excerpt !== null) {
            $entry['description'] = $item->excerpt;
        }

        $entry['content_encoded'] = $item->content;

        if ($item->author !== null) {
            $entry['dc_creator'] = $item->author;
        }

        if ($item->date instanceof DateTimeImmutable) {
            $entry['dc_date'] = $this->atomDate($item->date);
        }

        $entry['dc_identifier'] = $item->guid ?? $item->effectiveUrl ?? $item->link;

        if ($item->language !== null) {
            $entry['dc_language'] = $item->language;
        }

        if ($item->type !== null) {
            $entry['dc_type'] = $item->type;
        }

        if ($item->categories !== []) {
            $entry['category'] = count($item->categories) === 1
                ? $item->categories[0]
                : array_values($item->categories);
        }

        if ($item->date instanceof DateTimeImmutable) {
            $entry['pubDate'] = $this->rssDate($item->date);
        }

        if ($item->guid !== null) {
            $entry['guid'] = [
                '@attributes' => ['isPermaLink' => $this->isPermalink($item->guid) ? 'true' : 'false'],
                '@value' => $item->guid,
            ];
        }

        if ($item->thumbnail instanceof MediaThumbnail) {
            $entry['media:thumbnail'] = ['@attributes' => $this->thumbnailAttributes($item->thumbnail)];
        }

        if ($item->enclosures !== []) {
            $media = array_map($this->enclosure(...), $item->enclosures);
            $entry['media:content'] = count($media) === 1 ? $media[0] : $media;
        }

        return $entry;
    }

    /**
     * @return array<string, string>
     */
    private function thumbnailAttributes(MediaThumbnail $thumbnail): array
    {
        $attributes = ['url' => $thumbnail->url];

        if ($thumbnail->width !== null) {
            $attributes['width'] = (string) $thumbnail->width;
        }

        if ($thumbnail->height !== null) {
            $attributes['height'] = (string) $thumbnail->height;
        }

        return $attributes;
    }

    /**
     * @return array{'@attributes': array<string, string>}
     */
    private function enclosure(Enclosure $enclosure): array
    {
        $attributes = ['url' => $enclosure->url];

        if ($enclosure->type !== null) {
            $attributes['type'] = $enclosure->type;
        }

        if ($enclosure->length !== null) {
            $attributes['fileSize'] = (string) $enclosure->length;
        }

        return ['@attributes' => $attributes];
    }

    private function atomDate(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }

    private function rssDate(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('D, d M Y H:i:s O');
    }

    private function isPermalink(string $guid): bool
    {
        return filter_var($guid, FILTER_VALIDATE_URL) !== false;
    }
}
