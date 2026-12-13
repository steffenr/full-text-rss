<?php

declare(strict_types=1);

namespace App\Domain\SitePattern;

/**
 * Pattern file names to try for a host, most specific first: the exact host,
 * its leading-dot wildcard, then for each parent domain the `*.` and leading
 * dot wildcards and the bare parent. Stops at two labels.
 */
final class HostMatcher
{
    public function normalise(string $host): string
    {
        $host = rtrim(strtolower(trim($host)), '.');

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /**
     * @return list<string>
     */
    public function candidates(string $host): array
    {
        $host = $this->normalise($host);

        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host === '' ? [] : [$host];
        }

        $candidates = [$host, '.'.$host];
        $labels = explode('.', $host);

        for ($i = 1; count($labels) - $i >= 2; $i++) {
            $parent = implode('.', array_slice($labels, $i));
            array_push($candidates, '*.'.$parent, '.'.$parent, $parent);
        }

        return $candidates;
    }
}
