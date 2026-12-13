<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedItem;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Conditional-GET support for feed responses: ETag over the body,
 * Last-Modified from the newest item, Cache-Control/Expires from the TTL,
 * and 304 for matching If-None-Match / fresh If-Modified-Since.
 */
trait SetsCacheHeaders
{
    protected function cacheable(Request $request, Response $response, Feed $feed, int $ttl): Response
    {
        $response->setEtag(sha1((string) $response->getContent()));
        $lastModified = $this->lastModified($feed);

        if ($lastModified instanceof DateTimeImmutable) {
            $response->setLastModified($lastModified);
        }

        if ($ttl > 0) {
            $response->setPublic();
            $response->setMaxAge($ttl);
            $response->setExpires(new DateTimeImmutable('@'.(time() + $ttl)));
        } else {
            $response->headers->set('Cache-Control', 'no-cache, private');
        }

        $response->isNotModified($request);

        return $response;
    }

    private function lastModified(Feed $feed): ?DateTimeImmutable
    {
        $dates = array_filter(array_map(static fn (FeedItem $item): ?DateTimeImmutable => $item->date, $feed->items));

        if ($dates === []) {
            return null;
        }

        return max($dates)->setTimezone(new DateTimeZone('UTC'));
    }
}
