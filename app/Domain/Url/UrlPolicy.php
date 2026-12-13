<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * Allow/block matching kept behaviourally identical to the original: both
 * lists are case-insensitive substrings of the whole URL, and the blocked
 * message is what the caller sees.
 */
final readonly class UrlPolicy
{
    /**
     * @param  list<string>  $allowed
     * @param  list<string>  $blocked
     */
    public function __construct(
        private array $allowed,
        private array $blocked,
        private string $blockedMessage,
    ) {}

    public function assertAllowed(Url $url): void
    {
        $candidate = mb_strtolower((string) $url);

        foreach ($this->patterns($this->blocked) as $pattern) {
            if (str_contains($candidate, $pattern)) {
                throw new BlockedUrl($this->blockedMessage);
            }
        }

        $allowed = $this->patterns($this->allowed);

        if ($allowed === []) {
            return;
        }

        foreach ($allowed as $pattern) {
            if (str_contains($candidate, $pattern)) {
                return;
            }
        }

        throw new BlockedUrl($this->blockedMessage);
    }

    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function patterns(array $patterns): array
    {
        $normalised = [];

        foreach ($patterns as $pattern) {
            $pattern = mb_strtolower(trim($pattern));

            if ($pattern !== '') {
                $normalised[] = $pattern;
            }
        }

        return $normalised;
    }
}
