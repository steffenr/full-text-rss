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
 * The extraction pipeline (spec §9): pre-clean (find/replace) → parse →
 * metadata → native-ad check → site pattern (strip + fields) → auto-detect
 * fallback → detected image → clean → images → links → result.
 */
final readonly class Extractor implements ArticleExtractor
{
    public function __construct(
        private MetadataExtractor $metadata = new MetadataExtractor,
        private BodyDetector $detector = new BodyDetector,
        private ContentCleaner $cleaner = new ContentCleaner,
        private ImageNormalizer $images = new ImageNormalizer,
        private LinkHandler $links = new LinkHandler,
        private PatternApplicator $patterns = new PatternApplicator,
        private NativeAdDetector $nativeAds = new NativeAdDetector,
    ) {}

    public function extract(FetchedPage $page, SitePattern $pattern, ExtractionOptions $options): ExtractionResult
    {
        $parser = $options->parser ?? $pattern->parser ?? ParserName::Html5Php;
        $debug = ['parser: '.$parser->value];

        try {
            $doc = HtmlDocument::fromHtml($this->preClean($page->body, $pattern), $parser->value);
        } catch (HtmlParseFailed $exception) {
            $debug[] = 'parse failed: '.$exception->getMessage();

            return $this->failed(null, null, false, $debug);
        }

        $metadata = $this->metadata->extract($doc, $page->effectiveUrl);
        $nativeAd = $this->nativeAds->detect($doc, $pattern);
        $matched = $this->patterns->apply($doc, $pattern, $page->effectiveUrl);
        $debug = [...$debug, ...$matched->debug];

        $body = $matched->body;

        if (! $body instanceof DOMNode) {
            if ($pattern->allowsAutodetect()) {
                $body = $this->detector->detect($doc);
                $debug[] = 'autodetected body';
            } else {
                $debug[] = 'autodetect disabled by pattern';
            }
        }

        if ($body instanceof DOMNode) {
            $debug[] = 'body: '.$body->nodeName;

            if ($pattern->insertDetectedImage !== false) {
                $this->insertDetectedImage($doc, $body, $metadata);
            }

            $this->cleaner->clean($doc, $body, $pattern->prune ?? true);
            $this->images->normalise($doc, $body, $page->effectiveUrl, $options->images);
            $this->links->handle($doc, $body, $options->links, $page->effectiveUrl);
        }

        if (! $body instanceof DOMNode || $this->wordCount($body->textContent) === 0) {
            $debug[] = 'no body found';

            return $this->failed($metadata, $matched, $nativeAd, $debug);
        }

        return new ExtractionResult(
            success: true,
            title: $matched->title ?? $metadata->title ?? '',
            bodyHtml: trim($doc->innerHtml($body)),
            author: $matched->author ?? $metadata->author,
            date: $matched->date ?? $metadata->date,
            language: $metadata->language,
            canonicalUrl: $metadata->canonicalUrl,
            openGraph: $metadata->openGraph,
            twitterCard: $metadata->twitterCard,
            nativeAd: $nativeAd,
            wordCount: $this->wordCount($body->textContent),
            nextPageUrl: $matched->nextPageUrl,
            debug: $debug,
            singlePageUrl: $matched->singlePageUrl,
        );
    }

    /**
     * Raw-HTML find/replace pairs from the pattern, applied before parsing.
     */
    private function preClean(string $html, SitePattern $pattern): string
    {
        foreach ($pattern->findString as $index => $needle) {
            $html = str_replace($needle, $pattern->replaceString[$index] ?? '', $html);
        }

        return $html;
    }

    /**
     * Prepend og:image when the body has no image of its own.
     */
    private function insertDetectedImage(HtmlDocument $doc, DOMNode $body, ArticleMetadata $metadata): void
    {
        $image = $metadata->openGraph['og_image'] ?? null;

        if ($image === null || $doc->xpath('descendant-or-self::img', $body) !== []) {
            return;
        }

        $element = $doc->document()->createElement('img');
        $element->setAttribute('src', $image);
        $element->setAttribute('alt', '');
        $body->insertBefore($element, $body->firstChild);
    }

    private function wordCount(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+(?:[\'’\-][\p{L}\p{N}]+)*/u', $text);
    }

    /**
     * @param  list<string>  $debug
     */
    private function failed(?ArticleMetadata $metadata, ?PatternResult $matched, bool $nativeAd, array $debug): ExtractionResult
    {
        return new ExtractionResult(
            success: false,
            title: $matched->title ?? $metadata->title ?? '',
            bodyHtml: '',
            author: $matched->author ?? $metadata?->author,
            date: $matched->date ?? $metadata?->date,
            language: $metadata?->language,
            canonicalUrl: $metadata?->canonicalUrl,
            openGraph: $metadata->openGraph ?? [],
            twitterCard: $metadata->twitterCard ?? [],
            nativeAd: $nativeAd,
            wordCount: 0,
            nextPageUrl: null,
            debug: $debug,
        );
    }
}
