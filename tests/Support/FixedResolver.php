<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Url\HostResolver;

final readonly class FixedResolver implements HostResolver
{
    /**
     * @param  list<string>  $addresses
     */
    public function __construct(private array $addresses) {}

    public function resolve(string $host): array
    {
        return $this->addresses;
    }
}
