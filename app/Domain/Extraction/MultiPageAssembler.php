<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Http\FetchedPage;
use App\Domain\Http\FetchFailure;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;

/**
 * Turns a first page into a whole article: a single-page (print) view
 * replaces it when available; otherwise next-page links are followed up to
 * the page cap, with loop protection. A failure on a later page keeps what
 * was already assembled. Never recurses.
 */
final readonly class MultiPageAssembler
{
    private const string PAGE_SEPARATOR = "\n";

    public function __construct(
        private ArticleExtractor $extractor,
        public int $maxPages = 3,
    ) {}

    /**
     * @param  callable(Url): (FetchedPage|FetchFailure)  $fetch
     */
    public function assemble(FetchedPage $first, SitePattern $pattern, ExtractionOptions $options, callable $fetch): ExtractionResult
    {
        $result = $this->extractor->extract($first, $pattern, $options);

        if (! $result->success) {
            return $result;
        }

        if ($result->singlePageUrl !== null) {
            $single = $this->singlePage($result->singlePageUrl, $pattern, $options, $fetch);

            if ($single instanceof ExtractionResult) {
                return $single;
            }

            $result = $this->withDebug($result, 'single page unavailable');
        }

        return $this->followNextPages($first, $result, $pattern, $options, $fetch);
    }

    /**
     * @param  callable(Url): (FetchedPage|FetchFailure)  $fetch
     */
    private function singlePage(string $url, SitePattern $pattern, ExtractionOptions $options, callable $fetch): ?ExtractionResult
    {
        $target = $this->url($url);
        $page = $target instanceof Url ? $fetch($target) : null;

        if (! $page instanceof FetchedPage) {
            return null;
        }

        $single = $this->extractor->extract($page, $pattern, $options);

        return $single->success ? $this->withDebug($single, 'single page used: '.$url) : null;
    }

    /**
     * @param  callable(Url): (FetchedPage|FetchFailure)  $fetch
     */
    private function followNextPages(FetchedPage $first, ExtractionResult $result, SitePattern $pattern, ExtractionOptions $options, callable $fetch): ExtractionResult
    {
        $seen = [(string) $first->requestedUrl => true, (string) $first->effectiveUrl => true];
        $bodies = [$result->bodyHtml];
        $words = $result->wordCount;
        $debug = $result->debug;
        $next = $result->nextPageUrl;
        $pages = 1;

        while ($next !== null && $pages < $this->maxPages) {
            $target = $this->url($next);

            if (! $target instanceof Url || isset($seen[(string) $target])) {
                $debug[] = 'next page skipped (loop or invalid): '.$next;

                break;
            }

            $seen[(string) $target] = true;
            $page = $fetch($target);

            if ($page instanceof FetchFailure) {
                $debug[] = 'next page failed: '.$page->reason;

                break;
            }

            $seen[(string) $page->effectiveUrl] = true;
            $part = $this->extractor->extract($page, $pattern, $options);

            if (! $part->success) {
                $debug[] = 'next page had no body: '.$next;

                break;
            }

            $bodies[] = $part->bodyHtml;
            $words += $part->wordCount;
            $debug[] = 'next page appended: '.$next;
            $next = $part->nextPageUrl;
            $pages++;
        }

        return new ExtractionResult(
            success: true,
            title: $result->title,
            bodyHtml: implode(self::PAGE_SEPARATOR, $bodies),
            author: $result->author,
            date: $result->date,
            language: $result->language,
            canonicalUrl: $result->canonicalUrl,
            openGraph: $result->openGraph,
            twitterCard: $result->twitterCard,
            nativeAd: $result->nativeAd,
            wordCount: $words,
            nextPageUrl: null,
            debug: $debug,
            singlePageUrl: $result->singlePageUrl,
        );
    }

    private function url(string $url): ?Url
    {
        try {
            return Url::fromString($url);
        } catch (InvalidUrl) {
            return null;
        }
    }

    private function withDebug(ExtractionResult $result, string $line): ExtractionResult
    {
        return new ExtractionResult(
            success: $result->success,
            title: $result->title,
            bodyHtml: $result->bodyHtml,
            author: $result->author,
            date: $result->date,
            language: $result->language,
            canonicalUrl: $result->canonicalUrl,
            openGraph: $result->openGraph,
            twitterCard: $result->twitterCard,
            nativeAd: $result->nativeAd,
            wordCount: $result->wordCount,
            nextPageUrl: $result->nextPageUrl,
            debug: [...$result->debug, $line],
            singlePageUrl: $result->singlePageUrl,
        );
    }
}
