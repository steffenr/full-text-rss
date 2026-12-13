<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\GenerateFeed\GenerateFeedCommand;
use App\Application\GenerateFeed\GenerateFeedHandler;
use App\Application\GenerateFeed\GenerateFeedResult;
use App\Application\Inspect\PageInspector;
use App\Domain\Extraction\DebugMode;
use App\Domain\Feed\FeedFormat;
use App\Http\Controllers\Concerns\SetsCacheHeaders;
use App\Http\Requests\FeedRequest;
use App\Http\Responses\PlainTextError;
use App\Http\Support\FeedGate;
use App\Http\Support\JsonpCallback;
use App\Infrastructure\Feed\FeedJsonWriter;
use App\Infrastructure\Feed\Rss2Writer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Feed endpoint (`/makefulltextfeed.php`, `/feed`): RSS 2.0 by default,
 * feed JSON with `format=json`, JSONP with a valid `callback`.
 */
final class FeedController extends Controller
{
    use SetsCacheHeaders;

    public function __invoke(
        Request $request,
        FeedGate $gate,
        GenerateFeedHandler $feeds,
        PageInspector $inspector,
        Rss2Writer $rss,
        FeedJsonWriter $json,
    ): SymfonyResponse {
        $feed = FeedRequest::fromArray($request->all());
        $check = $gate->check($request, $feed);

        if ($check instanceof SymfonyResponse) {
            return $check;
        }

        $callback = $feed->format === FeedFormat::Json ? $feed->callback : null;

        if ($callback !== null && ! JsonpCallback::isValid($callback)) {
            return PlainTextError::make('Invalid JSONP callback');
        }

        if ($feed->debug !== DebugMode::Off && $gate->debugAllowed($request)) {
            return match ($feed->debug) {
                DebugMode::RawHtml => self::plain($inspector->raw($feed)),
                DebugMode::ParsedHtml => self::plain($inspector->parsed($feed)),
                default => self::plain(self::diagnostics($feeds->handle(new GenerateFeedCommand($feed, $gate->selfUrl($request, $check)), $check->valid))),
            };
        }

        $result = $feeds->handle(new GenerateFeedCommand($feed, $gate->selfUrl($request, $check)), $check->valid);

        $response = match (true) {
            $callback !== null => new Response(JsonpCallback::wrap($callback, $json->write($result->feed)), 200, ['Content-Type' => 'application/javascript; charset=UTF-8']),
            $feed->format === FeedFormat::Json => new Response($json->write($result->feed), 200, ['Content-Type' => 'application/json; charset=UTF-8']),
            default => new Response($rss->write($result->feed), 200, ['Content-Type' => 'text/xml; charset=UTF-8']),
        };
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $this->cacheable($request, $response, $result->feed, config()->integer('fulltext.cache.ttl', 600));
    }

    public static function plain(string $body): Response
    {
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function diagnostics(GenerateFeedResult $result): string
    {
        $lines = [...$result->debug, '', sprintf('items: %d', count($result->feed->items))];

        foreach ($result->warnings as $warning) {
            $lines[] = 'warning: '.$warning->describe();
        }

        return implode("\n", $lines)."\n";
    }
}
