<?php

declare(strict_types=1);

namespace App\Http\Support;

/**
 * Access keys: a key is accepted as its plaintext value or as its index plus
 * a hash of the URL: `hmac_sha256(url, key)`, or the legacy `sha1(key . url)`
 * that existing clients compute. The redirect that hides a plaintext key
 * emits the HMAC form. Comparisons are constant-time.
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
                return new KeyCheck(true, (string) $index, hash_hmac('sha256', $url, $candidate), true);
            }
        }

        $candidate = $this->keys[$key] ?? null;

        if ($hash !== null && is_string($candidate) && $candidate !== '') {
            $hash = mb_strtolower($hash);

            if (hash_equals(hash_hmac('sha256', $url, $candidate), $hash) || hash_equals(sha1($candidate.$url), $hash)) {
                return new KeyCheck(true, $key, $hash, false);
            }
        }

        return new KeyCheck(false, null, null, false);
    }
}
