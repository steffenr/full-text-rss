<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Url\BlockedUrl;
use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;
use App\Domain\Url\UrlPolicy;
use App\Http\Requests\FeedRequest;
use App\Http\Responses\PlainTextError;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Everything the public endpoints check before any work is done: service
 * switch, URL presence/validity and allow/block lists. Only
 * these produce error responses; everything else degrades to defaults.
 */
final readonly class FeedGate
{
    public function __construct(private UrlPolicy $policy) {}

    public function check(FeedRequest $feed): ?Response
    {
        if (! config()->boolean('fulltext.enabled', true)) {
            return PlainTextError::make('Full-Text RSS is disabled on this server.', 503);
        }

        if ($feed->url === '') {
            return PlainTextError::make('No URL supplied');
        }

        try {
            $this->policy->assertAllowed(Url::fromUserInput($feed->url));
        } catch (InvalidUrl) {
            return PlainTextError::make('Invalid URL supplied');
        } catch (BlockedUrl $exception) {
            return PlainTextError::make($exception->getMessage(), 403);
        }

        return null;
    }

    /**
     * The URL of this very request. `inputhtml` is dropped, and so are the
     * `key`, `hash` and `key_redirect` parameters of the classic app, which
     * are accepted from old subscriptions but have no meaning here.
     */
    public function selfUrl(Request $http): string
    {
        $params = array_merge($http->query->all(), $http->request->all());
        unset($params['inputhtml'], $params['key'], $params['hash'], $params['key_redirect']);

        $url = $params['url'] ?? null;
        unset($params['url']);
        $ordered = $url === null ? $params : ['url' => $url, ...$params];

        return $http->url().'?'.http_build_query($ordered, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * `fulltext.debug`: true or "user" lets anyone see diagnostics, "admin"
     * only a logged-in admin session, false nobody.
     */
    public function debugAllowed(Request $http): bool
    {
        $setting = config('fulltext.debug');
        $setting = is_string($setting) ? mb_strtolower($setting) : $setting;

        if ($setting === 'admin') {
            return $http->hasSession() && $http->session()->get(config()->string('admin.session_key')) === true;
        }

        return $setting === true || in_array($setting, ['user', 'true', '1', 'yes'], true);
    }
}
