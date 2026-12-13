<?php

declare(strict_types=1);

namespace App\Infrastructure\Feed;

use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\FeedWriter;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The `extract.php` payload: one flat object per article, with keys in a fixed
 * order and nulls kept so consumers can rely on the shape.
 */
final readonly class SimpleJsonWriter implements FeedWriter
{
    public function write(Feed $feed): string
    {
        $item = $feed->items[0] ?? null;

        if (! $item instanceof FeedItem) {
            return json_encode(
                $this->emptyPayload(),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            );
        }

        return json_encode(
            $this->item($item),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function item(FeedItem $item): array
    {
        $url = $item->effectiveUrl ?? $item->link;

        return [
            'title' => $item->title,
            'excerpt' => $item->excerpt,
            'date' => $item->date instanceof DateTimeImmutable
                ? $item->date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM)
                : null,
            'author' => $item->author,
            'language' => $item->language,
            'url' => $item->link,
            'effective_url' => $item->effectiveUrl,
            'domain' => $this->domain($url),
            'word_count' => $this->wordCount($item->content),
            'content' => $item->content,
            'og_title' => $item->openGraph['og_title'] ?? null,
            'og_description' => $item->openGraph['og_description'] ?? null,
            'og_image' => $item->openGraph['og_image'] ?? null,
            'og_url' => $item->openGraph['og_url'] ?? null,
            'og_site_name' => $item->openGraph['og_site_name'] ?? null,
            'og_type' => $item->openGraph['og_type'] ?? null,
            'twitter_card' => $item->twitterCard['twitter_card'] ?? null,
            'twitter_title' => $item->twitterCard['twitter_title'] ?? null,
            'twitter_description' => $item->twitterCard['twitter_description'] ?? null,
            'twitter_image' => $item->twitterCard['twitter_image'] ?? null,
            'twitter_site' => $item->twitterCard['twitter_site'] ?? null,
            'twitter_creator' => $item->twitterCard['twitter_creator'] ?? null,
        ];
    }

    /**
     * @return array<string, null>
     */
    private function emptyPayload(): array
    {
        $keys = [
            'title', 'excerpt', 'date', 'author', 'language', 'url',
            'effective_url', 'domain', 'word_count', 'content',
            'og_title', 'og_description', 'og_image', 'og_url',
            'og_site_name', 'og_type', 'twitter_card', 'twitter_title',
            'twitter_description', 'twitter_image', 'twitter_site',
            'twitter_creator',
        ];

        $payload = [];

        foreach ($keys as $key) {
            $payload[$key] = null;
        }

        return $payload;
    }

    private function domain(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = mb_strtolower($host);

        return str_starts_with($host, 'www.') ? mb_substr($host, 4) : $host;
    }

    private function wordCount(string $html): int
    {
        $text = trim(strip_tags($html));

        if ($text === '') {
            return 0;
        }

        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? 0 : count($words);
    }
}
