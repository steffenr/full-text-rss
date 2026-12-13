<?php

declare(strict_types=1);

namespace App\Domain\SitePattern;

use App\Domain\Url\Url;

interface PatternRepository
{
    /**
     * The merged pattern for a page: host matches (custom over standard, exact
     * over wildcard over parent), else a fingerprint match on the HTML, then
     * `global` unless autodetection is disabled.
     */
    public function resolve(Url $url, string $html = ''): SitePattern;

    /**
     * The pattern stored for exactly this host (custom merged over standard),
     * without fallbacks.
     */
    public function find(string $host): ?SitePattern;

    /**
     * @return iterable<string, SitePattern> host => pattern, sorted by host
     */
    public function all(): iterable;

    /**
     * @throws PatternParseError when the host name is unsafe or the content invalid
     */
    public function save(string $host, string $content): void;

    public function delete(string $host): void;

    /**
     * Raw file content for a host, custom file first.
     */
    public function sourceOf(string $host): ?string;

    /**
     * Which files hold the pattern for exactly this host; null when none.
     */
    public function describe(string $host): ?PatternInfo;
}
