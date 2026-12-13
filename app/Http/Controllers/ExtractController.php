<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\ExtractArticle\ExtractArticleHandler;
use App\Application\Inspect\PageInspector;
use App\Domain\Extraction\DebugMode;
use App\Http\Requests\ExtractRequest;
use App\Http\Responses\PlainTextError;
use App\Http\Support\FeedGate;
use App\Http\Support\JsonpCallback;
use App\Infrastructure\Feed\SimpleJsonWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Simple-mode endpoint (`/extract.php`, `/extract`): one page in, one flat
 * JSON object out. Raw HTML may be posted as `inputhtml` instead of fetching.
 */
final class ExtractController extends Controller
{
    private const int MAX_INPUT_HTML_BYTES = 2 * 1024 * 1024;

    /**
     * Base URL for `inputhtml` posted without a `url`: only used to resolve
     * relative links, never fetched.
     */
    private const string INPUT_HTML_BASE = 'http://localhost/';

    public function __invoke(
        Request $request,
        FeedGate $gate,
        ExtractArticleHandler $articles,
        PageInspector $inspector,
        SimpleJsonWriter $writer,
    ): SymfonyResponse {
        $input = $request->all();
        $html = $input['inputhtml'] ?? null;

        if (is_string($html) && strlen($html) > self::MAX_INPUT_HTML_BYTES) {
            return PlainTextError::make('Input HTML is too large.', 413);
        }

        if (is_string($html) && $html !== '' && (! is_string($input['url'] ?? null) || trim($input['url']) === '')) {
            $input['url'] = self::INPUT_HTML_BASE;
        }

        $extract = ExtractRequest::fromArray($input);
        $check = $gate->check($request, $extract->feed);

        if ($check instanceof SymfonyResponse) {
            return $check;
        }

        $callback = $extract->feed->callback;

        if ($callback !== null && ! JsonpCallback::isValid($callback)) {
            return PlainTextError::make('Invalid JSONP callback');
        }

        if ($extract->feed->debug !== DebugMode::Off && $gate->debugAllowed($request)) {
            return match ($extract->feed->debug) {
                DebugMode::RawHtml => FeedController::plain($inspector->raw($extract->feed)),
                DebugMode::ParsedHtml => FeedController::plain($inspector->parsed($extract->feed)),
                default => FeedController::plain(FeedController::diagnostics($articles->handle($extract, $gate->selfUrl($request, $check), $check->valid))),
            };
        }

        $result = $articles->handle($extract, $gate->selfUrl($request, $check), $check->valid);
        $payload = $writer->write($result->feed);

        $response = $callback !== null
            ? new Response(JsonpCallback::wrap($callback, $payload), 200, ['Content-Type' => 'application/javascript; charset=UTF-8'])
            : new Response($payload, 200, ['Content-Type' => 'application/json; charset=UTF-8']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
