<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * DNS lookup port. The production implementation lives in Infrastructure so
 * domain policy can be tested without touching the network.
 */
interface HostResolver
{
    /**
     * @return list<string> every address the host resolves to
     */
    public function resolve(string $host): array;
}
