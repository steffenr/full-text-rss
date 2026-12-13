<?php

declare(strict_types=1);

namespace App\Application\Inspect;

use App\Domain\Html\HtmlParseFailed;
use App\Domain\Http\FetchedPage;
use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchOptions;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\Url\Url;
use App\Http\Requests\FeedRequest;
use App\Infrastructure\Html\HtmlDocument;

/**
 * Diagnostics for `debug=rawhtml|parsedhtml`: the input page as fetched, or
 * as the HTML parser sees it.
 */
final readonly class PageInspector
{
    public function __construct(
        private Fetcher $fetcher,
        private PatternRepository $patterns,
    ) {}

    public function raw(FeedRequest $request): string
    {
        if ($request->inputHtml !== null) {
            return $request->inputHtml;
        }

        $url = Url::fromUserInput($request->url);
        $page = $this->fetcher->fetch($url, new FetchOptions(headers: $this->patterns->resolve($url)->httpHeader, enforcePolicy: true));

        return $page instanceof FetchedPage ? $page->body : sprintf('fetch failed: %s %s', $page->reason, $page->message);
    }

    public function parsed(FeedRequest $request): string
    {
        $raw = $this->raw($request);

        try {
            return HtmlDocument::fromHtml($raw, $request->parser->value ?? 'html5php')->serialize();
        } catch (HtmlParseFailed $exception) {
            return 'parse failed: '.$exception->getMessage();
        }
    }
}
