<?php

declare(strict_types=1);

use App\Domain\Extraction\DebugMode;
use App\Domain\Extraction\LinkMode;
use App\Domain\Extraction\ParserName;
use App\Domain\Feed\FeedFormat;
use App\Domain\Url\AcceptMode;
use App\Http\Requests\FeedRequest;

it('falls back to defaults for junk values', function (): void {
    $request = FeedRequest::fromArray([
        'url' => 'example.com',
        'max' => 'abc',
        'links' => 'weird',
        'format' => 'xml',
        'lang' => '9',
        'parser' => 'nope',
        'xss' => 'maybe',
    ]);

    expect($request->max)->toBe(5)
        ->and($request->links)->toBe(LinkMode::Preserve)
        ->and($request->format)->toBe(FeedFormat::Rss)
        ->and($request->parser)->toBeNull()
        ->and($request->xss)->toBeNull()
        ->and($request->language)->toBeNull();
});

it('normalises schemes and accepts arrays without error', function (): void {
    $request = FeedRequest::fromArray([
        'url' => ['x'],
        'max' => ['9'],
        'links' => ['remove'],
    ]);

    expect($request->url)->toBe('')
        ->and($request->max)->toBe(5)
        ->and($request->links)->toBe(LinkMode::Preserve);
});

it('trims the url and keeps the legacy aliases untouched', function (string $given): void {
    expect(FeedRequest::fromArray(['url' => '  '.$given.'  '])->url)->toBe($given);
})->with(['https://example.com/a', 'example.com', 'sec://example.com/a', 'feed://example.com/feed']);

it('parses debug modes', function (string $input, string $expected): void {
    expect(FeedRequest::fromArray(['url' => 'x.test', 'debug' => $input])->debug)
        ->toBe(DebugMode::fromLegacy($expected));
})->with([
    ['1', 'Text'],
    ['rawhtml', 'RawHtml'],
    ['parsedhtml', 'ParsedHtml'],
    ['0', 'Off'],
    ['nonsense', 'Off'],
]);

it('parses the enum parameters case-insensitively', function (): void {
    $request = FeedRequest::fromArray([
        'url' => 'x.test',
        'links' => 'FootNotes',
        'format' => 'JSON',
        'parser' => 'HTML5PHP',
        'accept' => 'FEED',
    ]);

    expect($request->links)->toBe(LinkMode::Footnotes)
        ->and($request->format)->toBe(FeedFormat::Json)
        ->and($request->parser)->toBe(ParserName::Html5Php)
        ->and($request->accept)->toBe(AcceptMode::Feed);
});

it('treats images and key_redirect as flags with legacy defaults', function (): void {
    $default = FeedRequest::fromArray(['url' => 'x.test']);
    $off = FeedRequest::fromArray(['url' => 'x.test', 'images' => '0', 'key_redirect' => '0']);

    expect($default->images)->toBeTrue()
        ->and($default->keyRedirect)->toBeTrue()
        ->and($off->images)->toBeFalse()
        ->and($off->keyRedirect)->toBeFalse();
});

it('parses tri-state content flags', function (mixed $value, ?bool $expected): void {
    expect(FeedRequest::fromArray(['url' => 'x.test', 'content' => $value])->content)->toBe($expected);
})->with([
    ['0', false],
    ['1', true],
    ['', null],
    [null, null],
]);

it('accepts a max from the legacy l parameter and clamps to one', function (): void {
    expect(FeedRequest::fromArray(['url' => 'x.test', 'l' => '3'])->max)->toBe(3)
        ->and(FeedRequest::fromArray(['url' => 'x.test', 'max' => '0'])->max)->toBe(1)
        ->and(FeedRequest::fromArray(['url' => 'x.test', 'max' => '-4'])->max)->toBe(1);
});

it('maps the html parameter onto accept mode', function (): void {
    expect(FeedRequest::fromArray(['url' => 'x.test', 'html' => '1'])->accept)->toBe(AcceptMode::Html)
        ->and(FeedRequest::fromArray(['url' => 'x.test', 'html' => 'true'])->accept)->toBe(AcceptMode::Html);
});

it('ignores booleans and nested arrays for string fields', function (): void {
    $request = FeedRequest::fromArray([
        'url' => 'x.test',
        'key' => true,
        'siteconfig' => ['a' => 'b'],
        'callback' => 42,
    ]);

    expect($request->key)->toBeNull()
        ->and($request->siteConfig)->toBeNull()
        ->and($request->callback)->toBe('42');
});
