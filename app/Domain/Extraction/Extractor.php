<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Article\ArticleMetadata;
use App\Domain\Html\HtmlParseFailed;
use App\Domain\Http\FetchedPage;
use App\Domain\SitePattern\SitePattern;
use App\Infrastructure\Html\HtmlDocument;
use DOMNode;

/**
 * The extraction pipeline (spec §9): parse → pre-clean → site pattern →
 * auto-detect → metadata → result. Each stage is a private method so later
 * tasks fill them in without changing the sequence.
 */
final readonly class Extractor implements ArticleExtractor
{
    public function __construct(
        private MetadataExtractor $metadata = new MetadataExtractor,
        private BodyDetector $detector = new BodyDetector,
        private ContentCleaner $cleaner = new ContentCleaner,
        private ImageNormalizer $images = new ImageNormalizer,
        private LinkHandler $links = new LinkHandler,
    ) {}

    public function extract(FetchedPage $page, SitePattern $pattern, ExtractionOptions $options): ExtractionResult
    {
        $parser = $options->parser ?? $pattern->parser ?? ParserName::Html5Php;
        $debug = ['parser: '.$parser->value];

        try {
            $doc = HtmlDocument::fromHtml($this->preClean($page->body), $parser->value);
        } catch (HtmlParseFailed $exception) {
            $debug[] = 'parse failed: '.$exception->getMessage();

            return $this->failed(null, $debug);
        }

        $metadata = $this->metadata->extract($doc, $page->effectiveUrl);
        $body = $this->detectBody($doc);

        if ($body instanceof DOMNode) {
            $debug[] = 'body: '.$body->nodeName;
            $this->cleaner->clean($doc, $body);
            $this->images->normalise($doc, $body, $page->effectiveUrl, $options->images);
            $this->links->handle($doc, $body, $options->links, $page->effectiveUrl);
        }

        if (! $body instanceof DOMNode || $this->wordCount($body->textContent) === 0) {
            $debug[] = 'no body found';

            return $this->failed($metadata, $debug);
        }

        return new ExtractionResult(
            success: true,
            title: $metadata->title ?? '',
            bodyHtml: trim($doc->innerHtml($body)),
            author: $metadata->author,
            date: $metadata->date,
            language: $metadata->language,
            canonicalUrl: $metadata->canonicalUrl,
            openGraph: $metadata->openGraph,
            twitterCard: $metadata->twitterCard,
            nativeAd: false,
            wordCount: $this->wordCount($body->textContent),
            nextPageUrl: null,
            debug: $debug,
        );
    }

    /**
     * Raw-HTML rewriting before parsing (find/replace strings land here).
     */
    private function preClean(string $html): string
    {
        return $html;
    }

    private function detectBody(HtmlDocument $doc): ?DOMNode
    {
        return $this->detector->detect($doc);
    }

    private function wordCount(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’\-][\p{L}\p{N}]+)*/u', $text);
    }

    /**
     * @param  list<string>  $debug
     */
    private function failed(?ArticleMetadata $metadata, array $debug): ExtractionResult
    {
        return new ExtractionResult(
            success: false,
            title: $metadata->title ?? '',
            bodyHtml: '',
            author: $metadata?->author,
            date: $metadata?->date,
            language: $metadata?->language,
            canonicalUrl: $metadata?->canonicalUrl,
            openGraph: $metadata->openGraph ?? [],
            twitterCard: $metadata->twitterCard ?? [],
            nativeAd: false,
            wordCount: 0,
            nextPageUrl: null,
            debug: $debug,
        );
    }
}
