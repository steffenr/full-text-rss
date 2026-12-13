<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Url\BlockedUrl;
use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;
use App\Domain\Url\UrlPolicy;
use App\Http\Requests\FeedRequest;
use App\Http\Responses\PlainTextError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everything the public endpoints check before any work is done: service
 * switch, URL presence/validity, allow/block lists and access keys. Only
 * these produce error responses; everything else degrades to defaults.
 */
final readonly class FeedGate
{
    public function __construct(
        private UrlPolicy $policy,
        private ApiKeys $keys,
    ) {}

    public function check(Request $http, FeedRequest $feed): Response|KeyCheck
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

        $check = $this->keys->check($feed->key, $feed->hash, $feed->url);

        if (! $check->valid && config()->boolean('fulltext.key_required')) {
            return PlainTextError::make('A valid key must be supplied.', 403);
        }

        // Only GET/HEAD can be replayed from a URL: a redirected POST would
        // lose its body (inputhtml) and the hash would cover a placeholder URL.
        if ($check->valid && $check->plaintext && $feed->keyRedirect && $http->isMethodSafe() && ! $http->filled('inputhtml')) {
            return new RedirectResponse($this->selfUrl($http, $check));
        }

        return $check;
    }

    /**
     * The URL of this very request with the key replaced by its index and
     * hash, so the plaintext key never leaves the server again.
     */
    public function selfUrl(Request $http, KeyCheck $check): string
    {
        $params = array_merge($http->query->all(), $http->request->all());
        unset($params['inputhtml'], $params['key'], $params['hash']);

        if ($check->valid) {
            $params['key'] = $check->index;
            $params['hash'] = $check->hash;
        }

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
