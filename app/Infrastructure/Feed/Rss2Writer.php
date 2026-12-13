<?php

declare(strict_types=1);

namespace App\Infrastructure\Feed;

use App\Domain\Feed\Enclosure;
use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedImage;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\FeedWriter;
use App\Domain\Feed\MediaThumbnail;
use DateTimeImmutable;
use DateTimeZone;
use XMLWriter;

/**
 * The canonical RSS 2.0 renderer. Element order follows spec §7.3 so that
 * downstream consumers and the golden files stay stable.
 */
final readonly class Rss2Writer implements FeedWriter
{
    private const string ATOM = 'http://www.w3.org/2005/Atom';

    private const string CONTENT = 'http://purl.org/rss/1.0/modules/content/';

    private const string DC = 'http://purl.org/dc/elements/1.1/';

    private const string MEDIA = 'http://search.yahoo.com/mrss/';

    public function __construct(private ?string $stylesheet = null) {}

    public function write(Feed $feed): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->setIndentString('  ');
        $writer->startDocument('1.0', 'UTF-8');

        if ($this->stylesheet !== null) {
            $writer->startPi('xml-stylesheet');
            $writer->text(sprintf('type="text/xsl" href="%s"', $this->stylesheet));
            $writer->endPi();
        }

        $writer->startElement('rss');
        $writer->writeAttribute('version', '2.0');
        $writer->writeAttribute('xmlns:atom', self::ATOM);
        $writer->writeAttribute('xmlns:content', self::CONTENT);
        $writer->writeAttribute('xmlns:dc', self::DC);
        $writer->writeAttribute('xmlns:media', self::MEDIA);

        $writer->startElement('channel');
        $writer->writeElement('title', $feed->title);
        $writer->writeElement('link', $feed->link ?? $feed->sourceUrl);
        $writer->writeElement('description', $feed->description);

        if ($feed->ttl !== null) {
            $writer->writeElement('ttl', (string) $feed->ttl);
        }

        $writer->startElement('atom:link');
        $writer->writeAttribute('rel', 'self');
        $writer->writeAttribute('href', $feed->selfUrl);
        $writer->writeAttribute('type', 'application/rss+xml');
        $writer->endElement();

        if ($feed->image instanceof FeedImage) {
            $writer->startElement('image');
            $writer->writeElement('url', $feed->image->url);
            $writer->writeElement('title', $feed->image->title ?? $feed->title);

            if ($feed->image->link !== null) {
                $writer->writeElement('link', $feed->image->link);
            }

            $writer->endElement();
        }

        foreach ($feed->items as $item) {
            $this->writeItem($writer, $item);
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return self::withoutForbiddenCharacters($writer->outputMemory());
    }

    /**
     * XMLWriter passes C0 controls (other than tab, LF, CR) and U+FFFE/U+FFFF
     * through unescaped; XML 1.0 forbids them, and a single one makes readers
     * reject the whole feed. They carry no meaning in feed text, so drop them.
     */
    private static function withoutForbiddenCharacters(string $xml): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', $xml) ?? $xml;
    }

    private function writeItem(XMLWriter $writer, FeedItem $item): void
    {
        $writer->startElement('item');
        $writer->writeElement('title', $item->title);
        $writer->writeElement('link', $item->link);

        if ($item->excerpt !== null) {
            $writer->writeElement('description', $item->excerpt);
        }

        $writer->writeElement('content:encoded', $item->content);

        if ($item->author !== null) {
            $writer->writeElement('dc:creator', $item->author);
        }

        if ($item->date instanceof DateTimeImmutable) {
            $writer->writeElement('dc:date', $this->atomDate($item->date));
        }

        $writer->writeElement('dc:identifier', $this->identifier($item));

        if ($item->language !== null) {
            $writer->writeElement('dc:language', $item->language);
        }

        if ($item->type !== null) {
            $writer->writeElement('dc:type', $item->type);
        }

        foreach ($item->categories as $category) {
            $writer->writeElement('category', $category);
        }

        if ($item->date instanceof DateTimeImmutable) {
            $writer->writeElement('pubDate', $this->rssDate($item->date));
        }

        if ($item->guid !== null) {
            $writer->startElement('guid');
            $writer->writeAttribute('isPermaLink', $this->isPermalink($item->guid) ? 'true' : 'false');
            $writer->text($item->guid);
            $writer->endElement();
        }

        if ($item->thumbnail instanceof MediaThumbnail) {
            $writer->startElement('media:thumbnail');
            $writer->writeAttribute('url', $item->thumbnail->url);

            if ($item->thumbnail->width !== null) {
                $writer->writeAttribute('width', (string) $item->thumbnail->width);
            }

            if ($item->thumbnail->height !== null) {
                $writer->writeAttribute('height', (string) $item->thumbnail->height);
            }

            $writer->endElement();
        }

        foreach ($item->enclosures as $enclosure) {
            $this->writeEnclosure($writer, $enclosure);
        }

        $writer->endElement();
    }

    private function writeEnclosure(XMLWriter $writer, Enclosure $enclosure): void
    {
        $writer->startElement('media:content');
        $writer->writeAttribute('url', $enclosure->url);

        if ($enclosure->type !== null) {
            $writer->writeAttribute('type', $enclosure->type);
        }

        if ($enclosure->length !== null) {
            $writer->writeAttribute('fileSize', (string) $enclosure->length);
        }

        $writer->endElement();
    }

    private function atomDate(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }

    private function rssDate(DateTimeImmutable $date): string
    {
        return $date->setTimezone(new DateTimeZone('UTC'))->format('D, d M Y H:i:s O');
    }

    private function identifier(FeedItem $item): string
    {
        return $item->guid ?? $item->effectiveUrl ?? $item->link;
    }

    private function isPermalink(string $guid): bool
    {
        return filter_var($guid, FILTER_VALIDATE_URL) !== false;
    }
}
