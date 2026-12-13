<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

use App\Domain\Article\ExcerptGenerator;
use App\Domain\Cache\FeedCache;
use App\Domain\Extraction\DebugMode;
use App\Domain\Extraction\ExtractionOptions;
use App\Domain\Extraction\ExtractionResult;
use App\Domain\Extraction\LanguageDetector;
use App\Domain\Extraction\MultiPageAssembler;
use App\Domain\Extraction\Sanitizer;
use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedImage;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\FeedParseFailed;
use App\Domain\Feed\FeedReader;
use App\Domain\Feed\MediaThumbnail;
use App\Domain\Feed\ParsedFeed;
use App\Domain\Feed\ParsedFeedItem;
use App\Domain\Http\FetchedPage;
use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchFailure;
use App\Domain\Http\FetchOptions;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\AcceptMode;
use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;
use App\Http\Requests\FeedRequest;
use App\Infrastructure\Http\ProxyRegistry;
use Psr\Log\LoggerInterface;

/**
 * The feed use case: input URL → (feed of item pages | single page) → one
 * full-text feed. Per-item problems never abort the feed; they become an
 * error-message item (or are dropped with exclude-on-fail).
 */
final readonly class GenerateFeedHandler
{
    private const string NATIVE_AD_TYPE = 'native-ad';

    public function __construct(
        private Fetcher $fetcher,
        private FeedReader $reader,
        private PatternRepository $patterns,
        private MultiPageAssembler $assembler,
        private LanguageDetector $language,
        private Sanitizer $sanitizer,
        private ExcerptGenerator $excerpts,
        private LoggerInterface $logger,
        private FeedCache $cache,
        private FeedSettings $settings = new FeedSettings,
        private CacheKeyFactory $keys = new CacheKeyFactory,
        private ProxyRegistry $proxies = new ProxyRegistry([], false, false),
    ) {}

    public function handle(GenerateFeedCommand $command, bool $validKey = false): GenerateFeedResult
    {
        $key = $this->settings->cacheEnabled ? $this->keys->from($command->request, $validKey) : null;
        $cached = $key !== null && $command->request->debug === DebugMode::Off ? $this->cache->get($key) : null;

        if ($cached instanceof Feed) {
            return new GenerateFeedResult($this->withSelfUrl($cached, $command->selfUrl), ['cache: hit'], [], false);
        }

        $run = new FeedRun($command, $validKey, $this->resolvePolicy($command->request), $this->settings->requestBudget);
        $result = $this->generate($run);

        if ($key !== null && $run->succeeded > 0) {
            $this->cache->put($key, $result->feed, $this->settings->cacheTtl);
        }

        return $result;
    }

    private function withSelfUrl(Feed $feed, string $selfUrl): Feed
    {
        return new Feed($feed->title, $feed->description, $feed->link, $feed->image, $feed->ttl, $selfUrl, $feed->sourceUrl, $feed->items);
    }

    private function generate(FeedRun $run): GenerateFeedResult
    {
        $url = Url::fromUserInput($run->request->url);
        $input = $this->input($url, $run);

        if ($input instanceof FetchFailure) {
            return $this->inputFailed($url, $input->reason, $run);
        }

        if ($this->isFeed($input, $run->request->accept)) {
            try {
                $parsed = $this->reader->read($input);
            } catch (FeedParseFailed $exception) {
                return $this->inputFailed($url, 'feed could not be parsed: '.$exception->getMessage(), $run);
            }

            return $this->fromFeed($parsed, $input, $run);
        }

        if ($run->request->accept === AcceptMode::Feed) {
            return $this->inputFailed($url, 'input is not a feed', $run);
        }

        return $this->fromPage($input, $run);
    }

    private function resolvePolicy(FeedRequest $request): FeedPolicy
    {
        $settings = $this->settings;
        $favourFeedTitles = $settings->favourFeedTitles ?? ! $request->useExtractedTitle;

        return new FeedPolicy(
            content: $settings->content ?? $request->content ?? true,
            summary: $settings->summary ?? $request->summary ?? false,
            language: $settings->detectLanguage ?? $request->language ?? 1,
            xss: $settings->xssFilter ?? $request->xss ?? false,
            excludeOnFail: $settings->excludeOnFail ?? $request->excludeOnFail ?? false,
            effectiveUrl: $settings->favourEffectiveUrl ?? $request->useEffectiveUrl,
            extractedTitle: ! $favourFeedTitles,
            options: new ExtractionOptions(
                links: $request->links,
                images: $request->images,
                xss: $settings->xssFilter ?? $request->xss ?? false,
                parser: $settings->allowParserOverride ? $request->parser : null,
            ),
        );
    }

    private function input(Url $url, FeedRun $run): FetchedPage|FetchFailure
    {
        if ($run->request->inputHtml !== null && $run->request->accept === AcceptMode::Html) {
            $run->debug[] = 'input: supplied html for '.$url;

            return FetchedPage::fromHtml($run->request->inputHtml, $url);
        }

        $page = $this->fetcher->fetch($url, $this->fetchOptions($this->patterns->resolve($url), $run));
        $run->debug[] = $page instanceof FetchedPage
            ? sprintf('input: fetched %s (HTTP %d, %s)', $page->effectiveUrl, $page->status, $page->contentType)
            : sprintf('input: failed %s (%s)', $url, $page->reason);

        return $page;
    }

    private function isFeed(FetchedPage $page, AcceptMode $accept): bool
    {
        if ($accept !== AcceptMode::Auto) {
            return $accept === AcceptMode::Feed;
        }

        $head = (string) preg_replace('/^(?:\xEF\xBB\xBF|\s+|<\?xml[^>]*\?>|<\?xml-stylesheet[^>]*\?>|<!--.*?-->|<!DOCTYPE[^>]*>)+/is', '', substr($page->body, 0, 4096));

        return preg_match('/^<(?:rss|feed|rdf:RDF)\b/i', $head) === 1;
    }

    private function fromFeed(ParsedFeed $parsed, FetchedPage $input, FeedRun $run): GenerateFeedResult
    {
        $items = array_slice($parsed->items, 0, $this->settings->maxItems($run->request->max, $run->validKey));
        $run->debug[] = sprintf('input: feed with %d usable item(s), processing %d', count($parsed->items), count($items));

        $urls = [];

        foreach ($items as $index => $item) {
            $target = $this->url((string) $item->permalink);

            if ($target instanceof Url) {
                $urls[$index] = $target;
            }
        }

        $pages = $this->fetcher->fetchMany($urls, $this->fetchOptions(SitePattern::empty(), $run));
        $built = [];

        foreach ($items as $index => $item) {
            $page = $pages[$index] ?? new FetchFailure('invalid_url');
            $feedItem = $this->item($item, $page, $run);

            if ($feedItem instanceof FeedItem) {
                $built[] = $feedItem;
            }
        }

        $feed = new Feed(
            title: $parsed->title ?? (string) $input->effectiveUrl,
            description: $parsed->description ?? '',
            link: $parsed->link,
            image: $parsed->imageUrl !== null ? new FeedImage($parsed->imageUrl, $parsed->title, $parsed->link) : null,
            ttl: $parsed->ttl,
            selfUrl: $run->command->selfUrl,
            sourceUrl: (string) $input->requestedUrl,
            items: $built,
        );

        return $run->result($feed);
    }

    private function fromPage(FetchedPage $page, FeedRun $run): GenerateFeedResult
    {
        $run->debug[] = 'input: page '.$page->effectiveUrl;
        $source = new ParsedFeedItem(null, (string) $page->requestedUrl, null, null, null, null, [], []);
        $item = $this->item($source, $page, $run);

        $feed = new Feed(
            title: $item->title ?? (string) $page->requestedUrl,
            description: 'Full-text content of '.$page->requestedUrl,
            link: (string) $page->requestedUrl,
            image: null,
            ttl: null,
            selfUrl: $run->command->selfUrl,
            sourceUrl: (string) $page->requestedUrl,
            items: $item instanceof FeedItem ? [$item] : [],
        );

        return $run->result($feed);
    }

    /**
     * One source entry → one feed item, or null when it must be left out
     * (exclude-on-fail, removed native ad).
     */
    private function item(ParsedFeedItem $source, FetchedPage|FetchFailure $page, FeedRun $run): ?FeedItem
    {
        $permalink = (string) $source->permalink;
        $started = microtime(true);

        if ($page instanceof FetchFailure) {
            return $this->failedItem($source, $permalink, null, 'fetch failed: '.$page->reason, $run);
        }

        if ($run->outOfTime()) {
            return $this->failedItem($source, $permalink, null, 'request time budget exhausted', $run);
        }

        $pattern = $this->patterns->resolve($page->effectiveUrl, $page->body);
        $result = $this->assembler->assemble(
            $page,
            $pattern,
            $run->policy->options,
            fn (Url $url): FetchedPage|FetchFailure => $run->outOfTime()
                ? new FetchFailure('timeout', 'request time budget exhausted')
                : $this->fetcher->fetch($url, $this->fetchOptions($pattern, $run)),
        );

        array_push($run->debug, ...array_map(static fn (string $line): string => '  '.$line, $result->debug));

        if (! $result->success) {
            return $this->failedItem($source, $permalink, $result, 'no content extracted', $run);
        }

        if ($result->nativeAd && $this->settings->removeNativeAds) {
            $run->debug[] = 'item: native ad removed '.$permalink;

            return null;
        }

        $item = $this->buildItem($source, $page, $result, $run);
        $this->logger->debug('ftr.item', ['url' => $permalink, 'ms' => (int) round((microtime(true) - $started) * 1000), 'words' => $result->wordCount]);
        $run->debug[] = sprintf('item: ok %s (%d words)', $permalink, $result->wordCount);
        $run->succeeded++;

        return $item;
    }

    private function buildItem(ParsedFeedItem $source, FetchedPage $page, ExtractionResult $result, FeedRun $run): FeedItem
    {
        $policy = $run->policy;
        $content = $policy->xss ? $this->sanitizer->sanitize($result->bodyHtml) : $result->bodyHtml;
        $excerpt = $policy->summary || ! $policy->content ? $this->excerpts->generate($content) : null;

        if (! $policy->content) {
            $content = (string) $excerpt;
        }

        $extractedTitle = $result->title !== '' ? $result->title : null;
        $title = $policy->extractedTitle
            ? $extractedTitle ?? $source->title
            : $source->title ?? $extractedTitle;
        $image = $result->openGraph['og_image'] ?? null;

        return new FeedItem(
            title: $title ?? $source->permalink ?? (string) $page->requestedUrl,
            link: $policy->effectiveUrl ? (string) $page->effectiveUrl : (string) $source->permalink,
            content: $this->withMessages($content, $run),
            excerpt: $excerpt,
            author: $source->author ?? $result->author,
            date: $source->date ?? $result->date,
            effectiveUrl: (string) $page->effectiveUrl,
            language: $this->language->detect(strip_tags($content), $result->language, $policy->language),
            type: $result->nativeAd ? self::NATIVE_AD_TYPE : null,
            categories: $source->categories,
            enclosures: $this->settings->keepEnclosures ? $source->enclosures : [],
            guid: $source->permalink,
            thumbnail: is_string($image) && $image !== '' ? new MediaThumbnail($image) : null,
            openGraph: $result->openGraph,
            twitterCard: $result->twitterCard,
        );
    }

    private function failedItem(ParsedFeedItem $source, string $permalink, ?ExtractionResult $result, string $reason, FeedRun $run): ?FeedItem
    {
        $run->fail(new ItemFailure($permalink, $reason));
        $this->logger->info('ftr.item_failed', ['url' => $permalink, 'reason' => $reason]);

        if ($run->policy->excludeOnFail) {
            return null;
        }

        $original = $source->content ?? $source->description ?? '';
        $original = $original !== '' && $run->policy->xss ? $this->sanitizer->sanitize($original) : $original;
        $title = $source->title ?? ($result instanceof ExtractionResult && $result->title !== '' ? $result->title : null);

        return new FeedItem(
            title: $title ?? $permalink,
            link: $permalink,
            content: $this->withMessages($this->settings->errorMessage.$original, $run),
            excerpt: null,
            author: $source->author,
            date: $source->date,
            effectiveUrl: null,
            language: null,
            type: null,
            categories: $source->categories,
            enclosures: $this->settings->keepEnclosures ? $source->enclosures : [],
            guid: $source->permalink,
        );
    }

    private function inputFailed(Url $url, string $reason, FeedRun $run): GenerateFeedResult
    {
        $run->fail(new ItemFailure((string) $url, $reason));
        $this->logger->info('ftr.input_failed', ['host' => $url->host, 'reason' => $reason]);
        $items = [];

        if ($run->request->accept !== AcceptMode::Html) {
            $items[] = new FeedItem(
                title: (string) $url,
                link: (string) $url,
                content: $this->withMessages($this->settings->errorMessage, $run),
                excerpt: null,
                author: null,
                date: null,
                effectiveUrl: null,
                language: null,
                type: null,
                categories: [],
                enclosures: [],
                guid: (string) $url,
            );
        }

        $feed = new Feed(
            title: (string) $url,
            description: 'Full-text content of '.$url,
            link: (string) $url,
            image: null,
            ttl: null,
            selfUrl: $run->command->selfUrl,
            sourceUrl: (string) $url,
            items: $items,
        );

        return $run->result($feed);
    }

    private function withMessages(string $content, FeedRun $run): string
    {
        if ($run->validKey) {
            return $content;
        }

        return $this->settings->messagePrepend.$content.$this->settings->messageAppend;
    }

    private function fetchOptions(SitePattern $pattern, FeedRun $run): FetchOptions
    {
        return new FetchOptions(
            headers: $pattern->httpHeader,
            proxy: $this->proxies->resolve($run->request->proxy),
            enforcePolicy: true,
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
}
