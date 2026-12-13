<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

/**
 * Legacy `proxy` parameter semantics: `0` disables, `1` forces the default
 * proxy, a configured name selects that proxy, anything else means "default".
 * Overrides only apply when the operator allows them.
 */
final readonly class ProxyRegistry
{
    /**
     * @param  array<array-key, string>  $proxies  name => proxy URL; the first entry is the default
     */
    public function __construct(
        private array $proxies,
        private bool $enabled,
        private bool $allowOverride,
    ) {}

    public function resolve(?string $requested): ?string
    {
        $default = $this->proxies === [] ? null : array_first($this->proxies);

        if ($default === null) {
            return null;
        }

        if ($this->allowOverride && $requested !== null) {
            $requested = trim($requested);

            if ($requested === '0') {
                return null;
            }

            if ($requested === '1') {
                return $default;
            }

            if (array_key_exists($requested, $this->proxies)) {
                return $this->proxies[$requested];
            }
        }

        return $this->enabled ? $default : null;
    }
}
