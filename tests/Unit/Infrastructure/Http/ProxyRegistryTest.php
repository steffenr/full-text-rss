<?php

declare(strict_types=1);

use App\Infrastructure\Http\ProxyRegistry;

it('uses no proxy when none are configured', function (): void {
    expect(new ProxyRegistry([], true, true)->resolve('1'))->toBeNull();
});

it('applies the legacy override values', function (?string $requested, ?string $expected): void {
    $registry = new ProxyRegistry(['main' => 'http://proxy-a:8080', 'backup' => 'http://proxy-b:8080'], true, true);

    expect($registry->resolve($requested))->toBe($expected);
})->with([
    'default' => [null, 'http://proxy-a:8080'],
    'off' => ['0', null],
    'on' => ['1', 'http://proxy-a:8080'],
    'named' => ['backup', 'http://proxy-b:8080'],
    'unknown name' => ['nope', 'http://proxy-a:8080'],
]);

it('ignores overrides when they are not allowed', function (): void {
    $registry = new ProxyRegistry(['main' => 'http://proxy-a:8080', 'backup' => 'http://proxy-b:8080'], true, false);

    expect($registry->resolve('0'))->toBe('http://proxy-a:8080')
        ->and($registry->resolve('backup'))->toBe('http://proxy-a:8080');
});

it('stays off by default when disabled, but honours an explicit request', function (): void {
    $registry = new ProxyRegistry(['main' => 'http://proxy-a:8080'], false, true);

    expect($registry->resolve(null))->toBeNull()
        ->and($registry->resolve('1'))->toBe('http://proxy-a:8080');
});
