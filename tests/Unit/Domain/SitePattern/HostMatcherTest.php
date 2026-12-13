<?php

declare(strict_types=1);

use App\Domain\SitePattern\HostMatcher;

it('lists candidates from exact host to parent domains', function (): void {
    expect(new HostMatcher()->candidates('www.News.Example.com'))->toBe([
        'news.example.com',
        '.news.example.com',
        '*.example.com',
        '.example.com',
        'example.com',
    ]);
});

it('stops at the registrable-looking two-label domain', function (): void {
    expect(new HostMatcher()->candidates('example.com'))->toBe(['example.com', '.example.com']);
});

it('normalises hosts', function (string $input, string $expected): void {
    expect(new HostMatcher()->normalise($input))->toBe($expected);
})->with([
    ['WWW.Example.COM', 'example.com'],
    ['example.com.', 'example.com'],
    ['  blog.example.org ', 'blog.example.org'],
]);

it('treats ip addresses as exact only', function (): void {
    expect(new HostMatcher()->candidates('93.184.216.34'))->toBe(['93.184.216.34']);
});
