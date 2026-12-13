<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use App\Domain\Cache\FeedCache;
use App\Domain\Feed\Feed;
use Illuminate\Contracts\Cache\Repository;

/**
 * Feed cache on the configured Laravel store. Keys are namespaced by a
 * generation counter so flush() invalidates every feed without needing tag
 * support or clearing unrelated cache entries.
 */
final readonly class LaravelFeedCache implements FeedCache
{
    private const string PREFIX = 'ftr:feed:';

    private const string GENERATION_KEY = 'ftr:feed:generation';

    public function __construct(
        private Repository $store,
        private FeedCodec $codec = new FeedCodec,
    ) {}

    public function get(string $key): ?Feed
    {
        $payload = $this->store->get($this->key($key));

        return is_string($payload) ? $this->codec->decode($payload) : null;
    }

    public function put(string $key, Feed $feed, int $ttl): void
    {
        if ($ttl > 0) {
            $this->store->put($this->key($key), $this->codec->encode($feed), $ttl);
        }
    }

    public function forget(string $key): void
    {
        $this->store->forget($this->key($key));
    }

    public function flush(): void
    {
        $this->store->forever(self::GENERATION_KEY, $this->generation() + 1);
    }

    private function key(string $key): string
    {
        return self::PREFIX.$this->generation().':'.$key;
    }

    private function generation(): int
    {
        $generation = $this->store->get(self::GENERATION_KEY);

        return is_int($generation) ? $generation : 0;
    }
}
