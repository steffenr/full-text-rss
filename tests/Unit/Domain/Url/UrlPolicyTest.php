<?php

declare(strict_types=1);

use App\Domain\Url\BlockedUrl;
use App\Domain\Url\Url;
use App\Domain\Url\UrlPolicy;

it('matches allow and block lists on substrings', function (): void {
    $policy = new UrlPolicy(['example.com'], [], 'blocked');

    $policy->assertAllowed(Url::fromUserInput('https://news.example.com/a'));

    expect(fn () => $policy->assertAllowed(Url::fromUserInput('https://other.test/a')))
        ->toThrow(BlockedUrl::class);
});

it('does not let another host satisfy the allow list', function (string $url): void {
    $policy = new UrlPolicy(['example.com'], [], 'blocked');

    expect(fn () => $policy->assertAllowed(Url::fromUserInput($url)))->toThrow(BlockedUrl::class);
})->with([
    'https://evil.test/?x=example.com',
    'https://example.com.evil.test/a',
    'https://notexample.com/a',
    'https://evil.test/example.com/a',
]);

it('matches host and path prefixes', function (): void {
    $policy = new UrlPolicy(['https://example.com/news'], [], 'blocked');

    $policy->assertAllowed(Url::fromUserInput('https://example.com/news/today'));

    expect(fn () => $policy->assertAllowed(Url::fromUserInput('https://example.com/shop')))->toThrow(BlockedUrl::class);
});

it('blocks whenever a blocked fragment appears', function (): void {
    $policy = new UrlPolicy([], ['ads.example.com'], 'nope');

    expect(fn () => $policy->assertAllowed(Url::fromUserInput('https://ads.example.com/x')))
        ->toThrow(BlockedUrl::class, 'nope');
});

it('matches case-insensitively and ignores empty entries', function (): void {
    $allowed = new UrlPolicy(['', 'EXAMPLE.com'], [], 'blocked');
    $blocked = new UrlPolicy([], ['  ', 'BAD.test'], 'blocked');

    $allowed->assertAllowed(Url::fromUserInput('https://example.com/a'));

    expect(fn () => $blocked->assertAllowed(Url::fromUserInput('https://bad.test/a')))
        ->toThrow(BlockedUrl::class);
});

it('allows everything when both lists are empty', function (): void {
    $policy = new UrlPolicy([], [], 'blocked');

    $policy->assertAllowed(Url::fromUserInput('https://anything.test/a'));

    expect(true)->toBeTrue();
});
