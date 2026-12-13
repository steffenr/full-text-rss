<?php

declare(strict_types=1);

use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;

it('rejects credentialed and non-http urls', function (): void {
    expect(fn (): Url => Url::fromUserInput('ftp://x.test/a'))->toThrow(InvalidUrl::class)
        ->and(fn (): Url => Url::fromUserInput('http://u:p@x.test/'))->toThrow(InvalidUrl::class)
        ->and(fn (): Url => Url::fromUserInput(''))->toThrow(InvalidUrl::class)
        ->and(fn (): Url => Url::fromUserInput('http://'))->toThrow(InvalidUrl::class);
});

it('accepts bare hostnames and the legacy aliases', function (): void {
    expect((string) Url::fromUserInput('example.com/a'))->toBe('http://example.com/a')
        ->and((string) Url::fromUserInput('sec://example.com/a'))->toBe('https://example.com/a')
        ->and((string) Url::fromUserInput('feed://example.com/rss'))->toBe('http://example.com/rss')
        ->and((string) Url::fromUserInput('HTTPS://Example.COM/Path'))->toBe('https://example.com/Path');
});

it('drops default ports and keeps explicit ones', function (): void {
    expect((string) Url::fromUserInput('https://example.com:443/a'))->toBe('https://example.com/a')
        ->and((string) Url::fromUserInput('http://example.com:80/a'))->toBe('http://example.com/a')
        ->and((string) Url::fromUserInput('http://example.com:8080/a'))->toBe('http://example.com:8080/a')
        ->and(Url::fromUserInput('http://example.com:8080/a')->effectivePort())->toBe(8080)
        ->and(Url::fromUserInput('https://example.com/a')->effectivePort())->toBe(443);
});

it('normalises international hostnames', function (): void {
    expect(Url::fromUserInput('https://münchen.example/straße')->host)->toBe('xn--mnchen-3ya.example');
});

it('resolves relative references against the base', function (string $reference, string $expected): void {
    $base = Url::fromUserInput('https://example.com/a/b/page.html?x=1');

    expect((string) $base->resolve($reference))->toBe($expected);
})->with([
    ['/abs', 'https://example.com/abs'],
    ['sibling.html', 'https://example.com/a/b/sibling.html'],
    ['../up.html', 'https://example.com/a/up.html'],
    ['//other.test/x', 'https://other.test/x'],
    ['https://third.test/z', 'https://third.test/z'],
    ['?fresh=2', 'https://example.com/a/b/page.html?fresh=2'],
    ['#frag', 'https://example.com/a/b/page.html?x=1#frag'],
]);

it('refuses to resolve non-http references', function (): void {
    $base = Url::fromUserInput('https://example.com/a');

    expect(fn (): Url => $base->resolve('javascript:alert(1)'))->toThrow(InvalidUrl::class)
        ->and(fn (): Url => $base->resolve('mailto:x@example.com'))->toThrow(InvalidUrl::class);
});

it('exposes immutable with-helpers', function (): void {
    $url = Url::fromUserInput('https://example.com/a?x=1#top');

    expect((string) $url->withPath('/other'))->toBe('https://example.com/other?x=1#top')
        ->and((string) $url->withQuery(null))->toBe('https://example.com/a#top')
        ->and((string) $url->withQuery('y=2'))->toBe('https://example.com/a?y=2#top')
        ->and($url->path)->toBe('/a')
        ->and($url->query)->toBe('x=1')
        ->and($url->fragment)->toBe('top');
});

it('removes dot segments', function (): void {
    expect(Url::fromUserInput('https://example.com/a/./b/../c')->path)->toBe('/a/c');
});
