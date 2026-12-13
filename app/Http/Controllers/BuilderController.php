<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\GenerateFeed\FeedSettings;
use App\Application\GenerateFeed\GenerateFeedCommand;
use App\Application\GenerateFeed\GenerateFeedHandler;
use App\Domain\Extraction\Sanitizer;
use App\Domain\Feed\FeedItem;
use App\Http\Requests\FeedRequest;
use App\Http\Support\FeedGate;
use App\Infrastructure\Feed\FeedJsonWriter;
use App\Infrastructure\Feed\Rss2Writer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The feed builder (`/`) and its preview (`/preview`). The form's values are
 * the legacy feed parameters, so every preview has a shareable feed URL.
 */
final class BuilderController extends Controller
{
    /**
     * Parameters the builder form owns, in the order they appear in feed URLs.
     */
    private const array PARAMETERS = [
        'url', 'key', 'max', 'links', 'images', 'summary', 'format', 'lang', 'xss', 'exc',
        'parser', 'use_effective_url', 'use_extracted_title', 'debug',
    ];

    public function index(Request $request): View
    {
        return $this->form($request->query->all());
    }

    public function result(
        Request $request,
        FeedGate $gate,
        GenerateFeedHandler $feeds,
        Sanitizer $sanitizer,
        FeedSettings $settings,
        Rss2Writer $rss,
        FeedJsonWriter $json,
    ): View|SymfonyResponse {
        $input = $request->query->all();
        $feed = FeedRequest::fromArray($input);
        $check = $gate->check($request, $feed);

        if ($check instanceof Response) {
            return response($this->form($input, (string) $check->getContent()), 422);
        }

        if ($check instanceof SymfonyResponse) {
            return $check;
        }

        $feedUrl = $this->feedUrl($input);
        $result = $feeds->handle(new GenerateFeedCommand($feed, $feedUrl), $check->valid);

        return view('builder.result', [
            'feed' => $result->feed,
            'feedUrl' => $feedUrl,
            'items' => array_map(fn (FeedItem $item): array => [
                'item' => $item,
                'html' => $sanitizer->sanitize($item->content),
                'domain' => parse_url($item->effectiveUrl ?? $item->link, PHP_URL_HOST),
                'words' => str_word_count(strip_tags($item->content)),
                'failed' => str_contains($item->content, $settings->errorMessage),
            ], $result->feed->items),
            'rss' => $rss->write($result->feed),
            'json' => $this->prettyJson($json->write($result->feed)),
            'debug' => $gate->debugAllowed($request) ? FeedController::diagnostics($result) : null,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function form(array $input, ?string $error = null): View
    {
        return view('builder.index', [
            'values' => array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $input),
            'error' => $error,
            'defaults' => [
                'max' => config()->integer('fulltext.default_entries', 5),
                'limit' => config()->integer('fulltext.max_entries', 10),
            ],
            'presets' => [
                'parameters' => array_values(array_diff(self::PARAMETERS, ['key'])),
                'feedUrl' => route('feed.modern'),
                'builderUrl' => route('builder.index'),
            ],
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function feedUrl(array $input): string
    {
        $params = [];

        foreach (self::PARAMETERS as $name) {
            $value = $input[$name] ?? null;

            if (is_scalar($value) && (string) $value !== '') {
                $params[$name] = (string) $value;
            }
        }

        return route('feed.modern').'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function prettyJson(string $json): string
    {
        $decoded = json_decode($json);

        return $decoded === null ? $json : (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
