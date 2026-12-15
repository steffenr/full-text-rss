<?php

declare(strict_types=1);

use App\Application\GenerateFeed\CacheKeyFactory;
use App\Http\Requests\FeedRequest;

function cacheKey(array $input): string
{
    return new CacheKeyFactory()->from(FeedRequest::fromArray($input));
}

it('produces stable keys and ignores format, callback, debug and legacy key parameters', function (): void {
    $a = cacheKey(['url' => 'https://x.test/a', 'format' => 'json', 'key' => 'one', 'hash' => 'h', 'callback' => 'cb', 'debug' => '1']);
    $b = cacheKey(['url' => 'https://x.test/a', 'key' => 'two']);

    expect($a)->toBe($b)
        ->and($a)->toBe(cacheKey(['url' => 'https://x.test/a']))
        ->and($a)->toMatch('/^[0-9a-f]{64}$/');
});

it('changes with every output-affecting input', function (array $input): void {
    expect(cacheKey(['url' => 'https://x.test/a', ...$input]))->not->toBe(cacheKey(['url' => 'https://x.test/a']));
})->with([
    'url' => [['url' => 'https://x.test/b']],
    'max' => [['max' => '7']],
    'links' => [['links' => 'remove']],
    'images' => [['images' => '0']],
    'content' => [['content' => '0']],
    'summary' => [['summary' => '1']],
    'exc' => [['exc' => '1']],
    'lang' => [['lang' => '3']],
    'xss' => [['xss' => '1']],
    'parser' => [['parser' => 'libxml']],
    'proxy' => [['proxy' => 'p1']],
    'effective url' => [['use_effective_url' => '1']],
    'extracted title' => [['use_extracted_title' => '1']],
    'siteconfig' => [['siteconfig' => 'body: //div']],
    'accept' => [['accept' => 'html']],
    'inputhtml' => [['inputhtml' => '<p>x</p>']],
]);
