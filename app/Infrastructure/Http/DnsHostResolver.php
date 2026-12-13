<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Url\HostResolver;

/**
 * System resolver (A via the OS resolver, AAAA via DNS), memoised for the
 * lifetime of the instance so the guard and the pinned socket agree.
 */
final class DnsHostResolver implements HostResolver
{
    /** @var array<string, list<string>> */
    private array $memo = [];

    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        return $this->memo[$host] ??= $this->lookup($host);
    }

    /**
     * @return list<string>
     */
    private function lookup(string $host): array
    {
        $addresses = [];
        $ipv4 = @gethostbynamel($host);

        if (is_array($ipv4)) {
            $addresses = $ipv4;
        }

        $records = @dns_get_record($host, DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($addresses));
    }
}
