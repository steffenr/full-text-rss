<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * An absolute http(s) URL. Instances are immutable and always normalised:
 * lowercase scheme and host, no default port, no dot segments, no userinfo.
 */
final readonly class Url implements \Stringable
{
    public function __construct(
        public string $scheme,
        public string $host,
        public ?int $port,
        public string $path,
        public ?string $query,
        public ?string $fragment,
    ) {}

    public function __toString(): string
    {
        $host = str_contains($this->host, ':') ? '['.$this->host.']' : $this->host;
        $url = $this->scheme.'://'.$host;

        if ($this->port !== null) {
            $url .= ':'.$this->port;
        }

        $url .= $this->path;

        if ($this->query !== null) {
            $url .= '?'.$this->query;
        }

        if ($this->fragment !== null) {
            $url .= '#'.$this->fragment;
        }

        return $url;
    }

    /**
     * Parse what a legacy caller typed: bare hostnames get a scheme, and the
     * two historical aliases are mapped before normal parsing.
     */
    public static function fromUserInput(string $input): self
    {
        $input = trim($input);

        if ($input === '') {
            throw InvalidUrl::forInput($input);
        }

        if (preg_match('#^(sec|feed)://#i', $input, $matches) === 1) {
            $scheme = mb_strtolower((string) $matches[1]) === 'sec' ? 'https://' : 'http://';
            $input = $scheme.mb_substr($input, mb_strlen((string) $matches[0]));
        } elseif (str_starts_with($input, '//')) {
            $input = 'http:'.$input;
        } elseif (! str_contains($input, '://')) {
            $input = 'http://'.$input;
        }

        return self::fromString($input);
    }

    public static function fromString(string $input): self
    {
        $parts = parse_url($input);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw InvalidUrl::forInput($input);
        }

        $scheme = mb_strtolower($parts['scheme']);

        if ($scheme !== 'http' && $scheme !== 'https') {
            throw InvalidUrl::forInput($input);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw InvalidUrl::forInput($input);
        }

        $host = mb_strtolower($parts['host']);

        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        if ($host === '') {
            throw InvalidUrl::forInput($input);
        }

        if (preg_match('/[^\x20-\x7e]/', $host) === 1) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

            if ($ascii === false) {
                throw InvalidUrl::forInput($input);
            }

            $host = mb_strtolower($ascii);
        }

        $port = $parts['port'] ?? null;

        if ($port === ($scheme === 'https' ? 443 : 80)) {
            $port = null;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? $parts['query'] : null;
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? $parts['fragment'] : null;

        return new self(
            scheme: $scheme,
            host: $host,
            port: $port,
            path: self::removeDotSegments($parts['path'] ?? ''),
            query: $query,
            fragment: $fragment,
        );
    }

    public function effectivePort(): int
    {
        return $this->port ?? ($this->scheme === 'https' ? 443 : 80);
    }

    public function withPath(string $path): self
    {
        return new self(
            scheme: $this->scheme,
            host: $this->host,
            port: $this->port,
            path: self::removeDotSegments($path),
            query: $this->query,
            fragment: $this->fragment,
        );
    }

    public function withQuery(?string $query): self
    {
        return new self(
            scheme: $this->scheme,
            host: $this->host,
            port: $this->port,
            path: $this->path,
            query: $query === '' ? null : $query,
            fragment: $this->fragment,
        );
    }

    /**
     * Resolve an RFC 3986 reference against this URL. Non-http(s) references
     * (javascript:, mailto:, data:) are rejected rather than silently kept.
     */
    public function resolve(string $reference): self
    {
        $reference = trim($reference);

        if ($reference === '') {
            return $this;
        }

        if (preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*:#', $reference) === 1) {
            return self::fromString($reference);
        }

        if (str_starts_with($reference, '//')) {
            return self::fromString($this->scheme.':'.$reference);
        }

        $fragment = null;
        $hashPosition = strpos($reference, '#');

        if ($hashPosition !== false) {
            $fragment = substr($reference, $hashPosition + 1);
            $reference = substr($reference, 0, $hashPosition);
        }

        $hasQuery = false;
        $referenceQuery = null;
        $queryPosition = strpos($reference, '?');

        if ($queryPosition !== false) {
            $referenceQuery = substr($reference, $queryPosition + 1);
            $reference = substr($reference, 0, $queryPosition);
            $hasQuery = true;
        }

        if ($reference === '') {
            $path = $this->path;
            $query = $hasQuery ? ($referenceQuery === '' ? null : $referenceQuery) : $this->query;
        } else {
            if (str_starts_with($reference, '/')) {
                $path = self::removeDotSegments($reference);
            } else {
                $baseDirectory = substr($this->path, 0, (int) strrpos($this->path, '/') + 1);

                if ($baseDirectory === '') {
                    $baseDirectory = '/';
                }

                $path = self::removeDotSegments($baseDirectory.$reference);
            }

            $query = $hasQuery ? ($referenceQuery === '' ? null : $referenceQuery) : null;
        }

        return new self(
            scheme: $this->scheme,
            host: $this->host,
            port: $this->port,
            path: $path,
            query: $query,
            fragment: $fragment === '' ? null : $fragment,
        );
    }

    private static function removeDotSegments(string $path): string
    {
        if ($path === '' || $path === '/') {
            return $path;
        }

        $segments = explode('/', $path);
        $normalised = [];
        $lastRawSegment = '';

        foreach ($segments as $segment) {
            $lastRawSegment = $segment;

            if ($segment === '.') {
                continue;
            }

            if ($segment === '..') {
                $last = end($normalised);

                if ($normalised !== [] && $last !== '' && $last !== '..') {
                    array_pop($normalised);
                }

                continue;
            }

            $normalised[] = $segment;
        }

        if (($lastRawSegment === '.' || $lastRawSegment === '..') && end($normalised) !== '') {
            $normalised[] = '';
        }

        $result = implode('/', $normalised);

        if (str_starts_with($path, '/') && ! str_starts_with($result, '/')) {
            $result = '/'.$result;
        }

        return $result;
    }
}
