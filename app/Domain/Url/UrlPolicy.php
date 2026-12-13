<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * Allow/block lists, case-insensitive: an entry is a host (with its
 * subdomains) or a `host/path` prefix. The blocked message is what the
 * caller sees.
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
        foreach ($this->patterns($this->blocked) as $pattern) {
            if (self::matches($pattern, $url)) {
                throw new BlockedUrl($this->blockedMessage);
            }
        }

        $allowed = $this->patterns($this->allowed);

        if ($allowed === []) {
            return;
        }

        foreach ($allowed as $pattern) {
            if (self::matches($pattern, $url)) {
                return;
            }
        }

        throw new BlockedUrl($this->blockedMessage);
    }

    /**
     * A pattern without a slash is a host: it matches that host and its
     * subdomains. A pattern with a slash is a prefix of `host/path`. Neither
     * can be satisfied by text in another host's path or query.
     */
    private static function matches(string $pattern, Url $url): bool
    {
        $host = mb_strtolower($url->host);
        $pattern = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $pattern);

        if (! str_contains($pattern, '/')) {
            return $host === $pattern || str_ends_with($host, '.'.$pattern);
        }

        $rest = (string) preg_replace('#^[a-z][a-z0-9+.-]*://[^/?\#]*#', '', mb_strtolower((string) $url));

        return str_starts_with($host.$rest, $pattern);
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
