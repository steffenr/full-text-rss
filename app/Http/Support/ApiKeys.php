<?php

declare(strict_types=1);

namespace App\Http\Support;

/**
 * Legacy access keys: a key is accepted as its plaintext value or as its
 * index plus `hash = sha1(key . url)`. Comparisons are constant-time.
 */
final readonly class ApiKeys
{
    /**
     * @param  array<array-key, mixed>  $keys  configured keys by index
     */
    public function __construct(private array $keys) {}

    public function check(?string $key, ?string $hash, string $url): KeyCheck
    {
        if ($key === null) {
            return KeyCheck::none();
        }

        foreach ($this->keys as $index => $candidate) {
            if (is_string($candidate) && $candidate !== '' && hash_equals($candidate, $key)) {
                return new KeyCheck(true, (string) $index, sha1($candidate.$url), true);
            }
        }

        $candidate = $this->keys[$key] ?? null;

        if ($hash !== null && is_string($candidate) && $candidate !== '' && hash_equals(sha1($candidate.$url), mb_strtolower($hash))) {
            return new KeyCheck(true, $key, mb_strtolower($hash), false);
        }

        return new KeyCheck(false, null, null, false);
    }
}
