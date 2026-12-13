<?php

declare(strict_types=1);

namespace App\Domain\Url;

/**
 * Rejects outbound targets that resolve into reserved address space. Every
 * answer must be public: a host answering with a mix of public and private
 * addresses is treated as hostile, because the second answer could be the one
 * the socket uses.
 */
final class SsrfGuard
{
    /** @var list<array{string, int}> */
    private const array RESERVED_V4 = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    /** @var list<array{string, int}> */
    private const array RESERVED_V6 = [
        ['100::', 64],
        ['2001::', 32],
        ['2001:db8::', 32],
        ['fc00::', 7],
        ['fe80::', 10],
        ['ff00::', 8],
    ];

    /** @var array<string, list<string>> */
    private array $resolved = [];

    public function __construct(
        private readonly HostResolver $resolver,
        private readonly bool $allowPrivate = false,
    ) {}

    public function assertAllowed(Url $url): void
    {
        $addresses = filter_var($url->host, FILTER_VALIDATE_IP) !== false
            ? [$url->host]
            : $this->resolver->resolve($url->host);

        if ($addresses === []) {
            throw BlockedUrl::forHost($url->host, 'host does not resolve');
        }

        foreach ($addresses as $address) {
            if (! $this->isPublicIp($address)) {
                throw BlockedUrl::forHost($url->host, 'host resolves to a non-public address');
            }
        }

        $this->resolved[$url->host] = $addresses;
    }

    /**
     * The address that was validated for this host. The fetcher pins it for
     * the socket so a second DNS answer cannot redirect the connection.
     */
    public function resolvedAddress(string $host): ?string
    {
        return $this->resolved[$host][0] ?? null;
    }

    public function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        if (strlen($packed) === 16) {
            $packed = self::embeddedIpv4($packed) ?? $packed;
        }

        if ($this->allowPrivate) {
            return true;
        }

        $ranges = strlen($packed) === 4 ? self::RESERVED_V4 : self::RESERVED_V6;

        foreach ($ranges as [$network, $prefix]) {
            if (self::inCidr($packed, $network, $prefix)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The IPv4 address that NAT64 (64:ff9b::/96), 6to4 (2002::/16) or an
     * IPv4-compatible address (::/96, which also covers `::` and `::1`)
     * carries, so the IPv4 ranges decide instead of the wrapper.
     */
    private static function embeddedIpv4(string $packed): ?string
    {
        if (str_starts_with($packed, "\0\x64\xff\x9b".str_repeat("\0", 8)) || str_starts_with($packed, str_repeat("\0", 12))) {
            return substr($packed, 12);
        }

        return str_starts_with($packed, "\x20\x02") ? substr($packed, 2, 4) : null;
    }

    private static function inCidr(string $packed, string $network, int $prefix): bool
    {
        $packedNetwork = inet_pton($network);

        if ($packedNetwork === false || strlen($packedNetwork) !== strlen($packed)) {
            return false;
        }

        $wholeBytes = intdiv($prefix, 8);

        if (strncmp($packed, $packedNetwork, $wholeBytes) !== 0) {
            return false;
        }

        $remainingBits = $prefix % 8;

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($packed[$wholeBytes]) & $mask) === (ord($packedNetwork[$wholeBytes]) & $mask);
    }
}
