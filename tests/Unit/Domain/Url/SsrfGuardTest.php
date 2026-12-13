<?php

declare(strict_types=1);

use App\Domain\Url\BlockedUrl;
use App\Domain\Url\SsrfGuard;
use App\Domain\Url\Url;
use Tests\Support\FixedResolver;

it('rejects private and loopback addresses', function (string $ip): void {
    expect(new SsrfGuard(new FixedResolver([$ip]), false)->isPublicIp($ip))->toBeFalse();
})->with([
    '127.0.0.1',
    '10.1.2.3',
    '172.16.0.1',
    '192.168.1.1',
    '169.254.169.254',
    '100.64.0.1',
    '0.0.0.0',
    '255.255.255.255',
    '::1',
    'fc00::1',
    'fe80::1',
    '::ffff:127.0.0.1',
    '::',
    '::7f00:1',
    '64:ff9b::7f00:1',
    '64:ff9b::a00:1',
    '2002:7f00:1::',
    '2002:c0a8:101::1',
    '2001:0:4136:e378:8000:63bf:3fff:fdd2',
    '100::1',
    '2001:db8::1',
]);

it('accepts NAT64 and 6to4 addresses that wrap a public IPv4', function (string $ip): void {
    expect(new SsrfGuard(new FixedResolver([$ip]))->isPublicIp($ip))->toBeTrue();
})->with(['64:ff9b::5db8:d822', '2002:5db8:d822::1']);

it('accepts public addresses', function (string $ip): void {
    expect(new SsrfGuard(new FixedResolver(['93.184.216.34']))->isPublicIp($ip))->toBeTrue();
})->with(['93.184.216.34', '8.8.8.8', '2606:2800:220:1:248:1893:25c8:1946']);

it('honours the private-network escape hatch only when enabled', function (): void {
    expect(new SsrfGuard(new FixedResolver(['10.0.0.1']), true)->isPublicIp('10.0.0.1'))->toBeTrue()
        ->and(new SsrfGuard(new FixedResolver(['10.0.0.1']), false)->isPublicIp('10.0.0.1'))->toBeFalse();
});

it('treats unparseable addresses as unsafe', function (): void {
    expect(new SsrfGuard(new FixedResolver([]))->isPublicIp('not-an-ip'))->toBeFalse();
});

it('blocks a host whose every answer is private', function (): void {
    $guard = new SsrfGuard(new FixedResolver(['127.0.0.1']));

    expect(fn () => $guard->assertAllowed(Url::fromUserInput('http://evil.test/')))->toThrow(BlockedUrl::class);
});

it('blocks a host that resolves to a mix of public and private answers', function (): void {
    $guard = new SsrfGuard(new FixedResolver(['93.184.216.34', '10.0.0.1']));

    expect(fn () => $guard->assertAllowed(Url::fromUserInput('http://mixed.test/')))->toThrow(BlockedUrl::class);
});

it('blocks a host that does not resolve at all', function (): void {
    $guard = new SsrfGuard(new FixedResolver([]));

    expect(fn () => $guard->assertAllowed(Url::fromUserInput('http://nxdomain.test/')))->toThrow(BlockedUrl::class);
});

it('allows a host that resolves publicly and reports the pinned address', function (): void {
    $guard = new SsrfGuard(new FixedResolver(['93.184.216.34']));
    $url = Url::fromUserInput('http://example.com/');

    $guard->assertAllowed($url);

    expect($guard->resolvedAddress($url->host))->toBe('93.184.216.34');
});

it('checks ip literal hosts directly instead of asking the resolver', function (string $input): void {
    $guard = new SsrfGuard(new FixedResolver(['93.184.216.34']));

    expect(fn () => $guard->assertAllowed(Url::fromUserInput($input)))->toThrow(BlockedUrl::class);
})->with(['http://127.0.0.1/', 'http://[::1]/', 'http://169.254.169.254/latest/meta-data']);

it('pins ip literal hosts to themselves', function (): void {
    $guard = new SsrfGuard(new FixedResolver(['1.1.1.1']));
    $guard->assertAllowed(Url::fromUserInput('http://93.184.216.34/'));

    expect($guard->resolvedAddress('93.184.216.34'))->toBe('93.184.216.34');
});
