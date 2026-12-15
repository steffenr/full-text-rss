<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    isolateNetwork();
    Http::fake([
        'x.test/feed' => Http::response((string) file_get_contents(__DIR__.'/../Fixtures/feeds/rss2.feed'), 200, ['Content-Type' => 'application/rss+xml']),
        '*' => Http::response(htmlFixture('article.html')),
    ]);
});

/**
 * Every documented parameter with valid and junk values, on both endpoints:
 * user input may change the output, never produce a server error.
 *
 * @return array<string, array{string, string}>
 */
function parameterMatrix(): array
{
    $values = [
        'max' => ['1', '10', '0', 'abc'],
        'links' => ['preserve', 'footnotes', 'remove', 'x'],
        'images' => ['0', '1', 'x'],
        'content' => ['0', '1', 'x'],
        'summary' => ['0', '1', 'x'],
        'exc' => ['0', '1', 'x'],
        'lang' => ['0', '1', '2', '3', '9'],
        'l' => ['3', 'x'],
        'format' => ['json', 'rss', 'x'],
        'xss' => ['0', '1', 'x'],
        'parser' => ['libxml', 'html5php', 'x'],
        'proxy' => ['0', 'none', 'x'],
        'use_effective_url' => ['0', '1'],
        'use_extracted_title' => ['0', '1'],
        'siteconfig' => ['body: //article', ''],
        'debug' => ['1', 'rawhtml', 'parsedhtml', 'x'],
        'accept' => ['html', 'feed', 'auto', 'x'],
        'html' => ['0', '1'],
        'key_redirect' => ['0', '1'],
        'hash' => ['abc'],
        'key' => ['0', 'x'],
    ];
    $cases = [];

    foreach (['/makefulltextfeed.php', '/extract.php'] as $path) {
        foreach ($values as $name => $options) {
            foreach ($options as $value) {
                $cases[sprintf('%s %s=%s', $path, $name, $value)] = [$path, $name.'='.urlencode($value)];
            }
        }
    }

    return $cases;
}

it('never answers a server error', function (string $path, string $query): void {
    foreach (['https://x.test/a', 'https://x.test/feed'] as $url) {
        expect($this->get($path.'?url='.urlencode($url).'&'.$query)->getStatusCode())->toBeLessThan(500, $path.' '.$query.' '.$url);
    }
})->with(parameterMatrix());
