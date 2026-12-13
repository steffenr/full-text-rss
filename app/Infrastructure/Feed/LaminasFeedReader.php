<?php

declare(strict_types=1);

namespace App\Infrastructure\Feed;

use App\Domain\Feed\Enclosure;
use App\Domain\Feed\FeedParseFailed;
use App\Domain\Feed\FeedReader;
use App\Domain\Feed\ParsedFeed;
use App\Domain\Feed\ParsedFeedItem;
use App\Domain\Http\FetchedPage;
use App\Domain\Url\Url;
use App\Domain\Url\UrlResolver;
use DateTimeImmutable;
use DateTimeInterface;
use DOMElement;
use DOMXPath;
use Laminas\Feed\Reader\Entry\Atom as AtomEntry;
use Laminas\Feed\Reader\Entry\EntryInterface;
use Laminas\Feed\Reader\Entry\Rss as RssEntry;
use Laminas\Feed\Reader\Feed\AbstractFeed;
use Laminas\Feed\Reader\Reader;
use Throwable;

/**
 * Reads RSS 0.9x/2.0, RSS 1.0 (RDF) and Atom. Tolerant by design: a broken
 * entry is skipped, never fatal; only an unreadable document fails.
 */
final readonly class LaminasFeedReader implements FeedReader
{
    private const string MEDIA_NS = 'http://search.yahoo.com/mrss/';

    public function __construct(
        private UrlResolver $resolver = new UrlResolver,
        private int $maxItems = 50,
    ) {}

    public function read(FetchedPage $page): ParsedFeed
    {
        if (trim($page->body) === '') {
            throw FeedParseFailed::because('empty document');
        }

        try {
            $feed = Reader::importString(self::withoutExternalDoctype($page->body));
        } catch (Throwable $exception) {
            throw FeedParseFailed::because($exception->getMessage(), $exception);
        }

        if (! $feed instanceof AbstractFeed) {
            throw FeedParseFailed::because('unsupported feed type');
        }

        $base = $page->effectiveUrl;

        return new ParsedFeed(
            title: $this->attempt(fn (): mixed => $feed->getTitle()),
            description: $this->attempt(fn (): mixed => $feed->getDescription()),
            link: $this->absolute($base, $this->attempt(fn (): mixed => $feed->getLink())),
            imageUrl: $this->absolute($base, $this->imageUrl($feed)),
            ttl: $this->ttl($feed),
            items: $this->items($feed, $base),
        );
    }

    /**
     * Laminas refuses every DOCTYPE. Old RSS 0.91 feeds carry an external one
     * (no internal subset, so no entity declarations); dropping it is safe.
     * A DOCTYPE with an internal subset (`[`) is left in place and rejected.
     */
    private static function withoutExternalDoctype(string $xml): string
    {
        return preg_replace('/\A(\xEF\xBB\xBF)?((?:\s*(?:<\?[^>]*\?>|<!--.*?-->))*)\s*<!DOCTYPE\s[^\[>]*>/is', '$1$2', $xml, 1) ?? $xml;
    }

    /**
     * @param  AbstractFeed<RssEntry|AtomEntry>  $feed
     * @return list<ParsedFeedItem>
     */
    private function items(AbstractFeed $feed, Url $base): array
    {
        $items = [];
        $seen = [];

        foreach ($feed as $entry) {
            if (count($items) >= $this->maxItems) {
                break;
            }

            try {
                $item = $this->item($entry, $base);
            } catch (Throwable) {
                continue;
            }

            if (! $item instanceof ParsedFeedItem || $item->permalink === null) {
                continue;
            }

            $key = mb_strtolower($item->permalink);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $items[] = $item;
        }

        return $items;
    }

    private function item(RssEntry|AtomEntry $entry, Url $base): ?ParsedFeedItem
    {
        $permalink = $this->absolute($base, $this->attempt(fn (): mixed => $entry->getPermalink()));

        if ($permalink === null) {
            return null;
        }

        return new ParsedFeedItem(
            title: $this->attempt(fn (): mixed => $entry->getTitle()),
            permalink: $permalink,
            description: $this->attempt(fn (): mixed => $entry->getDescription()),
            content: $this->attempt(fn (): mixed => $entry->getContent()),
            author: $this->author($entry),
            date: $this->date($entry),
            categories: $this->categories($entry),
            enclosures: $this->enclosures($entry, $base),
        );
    }

    private function author(EntryInterface $entry): ?string
    {
        try {
            $author = $entry->getAuthor();
        } catch (Throwable) {
            return null;
        }

        if (! is_array($author)) {
            return null;
        }

        return $this->text($author['name'] ?? $author['email'] ?? null);
    }

    private function date(EntryInterface $entry): ?DateTimeImmutable
    {
        foreach (['getDateModified', 'getDateCreated'] as $getter) {
            try {
                $date = $entry->{$getter}();
            } catch (Throwable) {
                continue;
            }

            if ($date instanceof DateTimeInterface) {
                return DateTimeImmutable::createFromInterface($date);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function categories(EntryInterface $entry): array
    {
        try {
            $values = $entry->getCategories()->getValues();
        } catch (Throwable) {
            return [];
        }

        $categories = [];

        foreach ($values as $value) {
            $category = $this->text($value);

            if ($category !== null && ! in_array($category, $categories, true)) {
                $categories[] = $category;
            }
        }

        return $categories;
    }

    /**
     * Plain enclosures first, then media:content, deduplicated by URL.
     *
     * @return list<Enclosure>
     */
    private function enclosures(RssEntry|AtomEntry $entry, Url $base): array
    {
        $candidates = [];

        try {
            $enclosure = $entry->getEnclosure();

            if (is_object($enclosure)) {
                $candidates[] = [
                    $enclosure->url ?? null,
                    $enclosure->type ?? null,
                    $enclosure->length ?? null,
                ];
            }
        } catch (Throwable) {
            // ignore unreadable enclosure
        }

        foreach ($this->mediaContents($entry) as $media) {
            $candidates[] = [
                $media->getAttribute('url'),
                $media->getAttribute('type'),
                $media->getAttribute('fileSize'),
            ];
        }

        $enclosures = [];

        foreach ($candidates as [$url, $type, $length]) {
            $absolute = $this->absolute($base, $url);

            if ($absolute === null || isset($enclosures[$absolute])) {
                continue;
            }

            $enclosures[$absolute] = new Enclosure(
                url: $absolute,
                type: $this->text($type),
                length: is_numeric($length) && (int) $length > 0 ? (int) $length : null,
            );
        }

        return array_values($enclosures);
    }

    /**
     * @return list<DOMElement>
     */
    private function mediaContents(RssEntry|AtomEntry $entry): array
    {
        try {
            $element = $entry->getElement();
            $document = $element->ownerDocument;

            if ($document === null) {
                return [];
            }

            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('media', self::MEDIA_NS);
            $nodes = $xpath->query('media:content[@url] | media:group/media:content[@url]', $element);
        } catch (Throwable) {
            return [];
        }

        if ($nodes === false) {
            return [];
        }

        $elements = [];

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    /**
     * @param  AbstractFeed<RssEntry|AtomEntry>  $feed
     */
    private function imageUrl(AbstractFeed $feed): ?string
    {
        if (! method_exists($feed, 'getImage')) {
            return null;
        }

        try {
            $image = $feed->getImage();
        } catch (Throwable) {
            return null;
        }

        return is_array($image) ? $this->text($image['uri'] ?? null) : null;
    }

    /**
     * @param  AbstractFeed<RssEntry|AtomEntry>  $feed
     */
    private function ttl(AbstractFeed $feed): ?int
    {
        try {
            $ttl = new DOMXPath($feed->getDomDocument())->evaluate('string(/rss/channel/ttl)');
        } catch (Throwable) {
            return null;
        }

        return is_string($ttl) && ctype_digit(trim($ttl)) ? (int) trim($ttl) : null;
    }

    private function absolute(Url $base, mixed $reference): ?string
    {
        $reference = $this->text($reference);

        if ($reference === null) {
            return null;
        }

        $url = $this->resolver->resolve($base, $reference);

        return $url instanceof Url ? (string) $url : null;
    }

    /**
     * @param  callable(): mixed  $read
     */
    private function attempt(callable $read): ?string
    {
        try {
            return $this->text($read());
        } catch (Throwable) {
            return null;
        }
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
