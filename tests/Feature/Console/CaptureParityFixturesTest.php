<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;

function parityCaptureDir(): string
{
    $dir = sys_get_temp_dir().'/parity-capture-'.bin2hex(random_bytes(4));
    mkdir($dir);
    register_shutdown_function(static fn (): bool => new Filesystem()->deleteDirectory($dir));

    return $dir;
}

it('captures page, oracle output and expectations per url', function (): void {
    $dir = parityCaptureDir();
    file_put_contents($dir.'/urls.txt', "# comment\nhttps://news.example.com/World/Story-1?x=1\n\n");
    Http::fake([
        'news.example.com/*' => Http::response('<html><body><p>Gr'.chr(0xFC).'n</p></body></html>', 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']),
        'oracle.test/*' => Http::response([
            'title' => 'Story', 'author' => 'Jane', 'date' => '2026-01-02T10:00:00Z', 'language' => 'en',
            'content' => '<p>Story &amp; text</p>',
        ]),
    ]);

    $this->artisan('ftr:parity:capture', ['urls' => $dir.'/urls.txt', '--oracle' => 'https://oracle.test', '--out' => $dir])
        ->expectsOutputToContain('captured news-example-com-world-story-1')
        ->assertSuccessful();

    $fixture = $dir.'/news-example-com-world-story-1';
    $expectations = json_decode((string) file_get_contents($fixture.'/expectations.json'), true);

    expect(file_get_contents($fixture.'/page.html'))->toContain('Grün')
        ->and(json_decode((string) file_get_contents($fixture.'/legacy.json'), true)['title'])->toBe('Story')
        ->and($expectations)->toMatchArray([
            'url' => 'https://news.example.com/World/Story-1?x=1',
            'title' => 'Story',
            'author' => 'Jane',
            'date' => '2026-01-02T10:00:00Z',
            'language' => 'en',
            'expected_text' => 'Story & text',
            'boilerplate_markers' => [],
            'min_recall' => 0.85,
        ]);

    Http::assertSent(fn ($request): bool => str_starts_with((string) $request->url(), 'https://oracle.test/extract.php?url=https%3A%2F%2Fnews.example.com'));
});

it('preserves hand-labelled markers on re-capture', function (): void {
    $dir = parityCaptureDir();
    file_put_contents($dir.'/urls.txt', 'https://x.test/a');
    mkdir($dir.'/x-test-a');
    file_put_contents($dir.'/x-test-a/expectations.json', json_encode(['url' => 'https://x.test/a', 'boilerplate_markers' => ['Subscribe'], 'min_recall' => 0.9]));
    Http::fake([
        'x.test/*' => Http::response('<p>page</p>'),
        'oracle.test/*' => Http::response(['title' => 'New', 'content' => '<p>new</p>']),
    ]);

    $this->artisan('ftr:parity:capture', ['urls' => $dir.'/urls.txt', '--oracle' => 'https://oracle.test', '--out' => $dir])->assertSuccessful();

    $expectations = json_decode((string) file_get_contents($dir.'/x-test-a/expectations.json'), true);

    expect($expectations['boilerplate_markers'])->toBe(['Subscribe'])
        ->and($expectations['min_recall'])->toBe(0.9)
        ->and($expectations['title'])->toBe('New');
});

it('reports failures and keeps going', function (): void {
    $dir = parityCaptureDir();
    file_put_contents($dir.'/urls.txt', "https://down.test/a\nnot a url\nhttps://ok.test/b");
    Http::fake([
        'down.test/*' => Http::response('', 503),
        'ok.test/*' => Http::response('<p>ok</p>'),
        'oracle.test/*' => Http::response(['title' => 'Ok', 'content' => '<p>ok</p>']),
    ]);

    $this->artisan('ftr:parity:capture', ['urls' => $dir.'/urls.txt', '--oracle' => 'https://oracle.test', '--out' => $dir])
        ->expectsOutputToContain('failed https://down.test/a')
        ->expectsOutputToContain('failed not a url')
        ->expectsOutputToContain('captured ok-test-b')
        ->assertFailed();

    expect(is_dir($dir.'/ok-test-b'))->toBeTrue();
});

it('fails when the url list is missing', function (): void {
    $this->artisan('ftr:parity:capture', ['urls' => '/nonexistent/urls.txt'])->assertFailed();
});

it('stores the page a meta refresh redirect points to', function (): void {
    $dir = parityCaptureDir();
    file_put_contents($dir.'/urls.txt', "https://moved.example.com/old.html\n");
    Http::fake([
        'moved.example.com/old.html' => Http::response('<html><head><title>Redirect</title><meta http-equiv="refresh" content="0; url=/new/"></head></html>', 200, ['Content-Type' => 'text/html']),
        'moved.example.com/new/' => Http::response('<html><body><article><p>Moved article body</p></article></body></html>', 200, ['Content-Type' => 'text/html']),
        'oracle.test/*' => Http::response(['title' => 'Moved', 'content' => '<p>Moved article body</p>']),
    ]);

    $this->artisan('ftr:parity:capture', ['urls' => $dir.'/urls.txt', '--oracle' => 'https://oracle.test', '--out' => $dir])->assertSuccessful();

    expect(file_get_contents($dir.'/moved-example-com-old-html/page.html'))->toContain('Moved article body');
});

it('rejects pages the oracle could not extract', function (): void {
    $dir = parityCaptureDir();
    file_put_contents($dir.'/urls.txt', "https://empty.example.com/a\n");
    Http::fake([
        'empty.example.com/*' => Http::response('<html><body><p>text</p></body></html>', 200, ['Content-Type' => 'text/html']),
        'oracle.test/*' => Http::response(['title' => null, 'content' => '', 'word_count' => 0]),
    ]);

    $this->artisan('ftr:parity:capture', ['urls' => $dir.'/urls.txt', '--oracle' => 'https://oracle.test', '--out' => $dir])
        ->expectsOutputToContain('oracle extracted no content')
        ->assertFailed();

    expect(is_dir($dir.'/empty-example-com-a'))->toBeFalse();
});
