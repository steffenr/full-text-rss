<?php

declare(strict_types=1);

namespace App\Domain\Cache;

use App\Domain\Feed\Feed;

interface FeedCache
{
    public function get(string $key): ?Feed;

    public function put(string $key, Feed $feed, int $ttl): void;

    public function forget(string $key): void;

    /**
     * Invalidate every cached feed.
     */
    public function flush(): void;
}
