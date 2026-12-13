<?php

declare(strict_types=1);

use App\Domain\Http\FetchedPage;
use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchFailure;
use App\Domain\Http\FetchOptions;
use App\Domain\Url\SsrfGuard;
use App\Domain\Url\Url;
use App\Domain\Url\UrlPolicy;
use App\Infrastructure\Http\CharsetDecoder;
use App\Infrastructure\Http\GuzzleFetcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FixedResolver;

function publicFetcher(array $security = []): GuzzleFetcher
{
    return new GuzzleFetcher(
        new SsrfGuard(new FixedResolver(['93.184.216.34'])),
        new CharsetDecoder,
        array_replace((array) config('security'), $security),
    );
}

beforeEach(function (): void {
    Http::preventStrayRequests();
});

it('resolves and pins the ip, and rejects private targets', function (): void {
    Http::fake(['*' => Http::response('ok')]);
    $fetcher = new GuzzleFetcher(new SsrfGuard(new FixedResolver(['127.0.0.1'])), new CharsetDecoder, (array) config('security'));

    $result = $fetcher->fetch(Url::fromUserInput('http://evil.test/'));

    expect($result)->toBeInstanceOf(FetchFailure::class)
        ->and($result->reason)->toBe('blocked');
    Http::assertNothingSent();
});

it('follows redirects only within policy and reports the effective url', function (): void {
    Http::fake([
        'http://a.test/*' => Http::response('', 302, ['Location' => 'http://b.test/final']),
        'http://b.test/*' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
    ]);

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test/start'));

    expect($result)->toBeInstanceOf(FetchedPage::class)
        ->and((string) $result->effectiveUrl)->toContain('b.test/final')
        ->and((string) $result->requestedUrl)->toBe('http://a.test/start')
        ->and($result->body)->toBe('<html>ok</html>')
        ->and($result->contentType)->toBe('text/html; charset=UTF-8');
});

it('applies the allow list to every redirect hop when asked to', function (): void {
    Http::fake([
        'http://a.test/*' => Http::response('', 302, ['Location' => 'http://other.test/final']),
        '*' => Http::response('secret'),
    ]);
    $fetcher = new GuzzleFetcher(
        new SsrfGuard(new FixedResolver(['93.184.216.34'])),
        new CharsetDecoder,
        (array) config('security'),
        policy: new UrlPolicy(['a.test'], [], 'blocked'),
    );

    $result = $fetcher->fetch(Url::fromUserInput('http://a.test/start'), new FetchOptions(enforcePolicy: true));

    expect($result)->toBeInstanceOf(FetchFailure::class)
        ->and($result->reason)->toBe('blocked');
    Http::assertSentCount(1);
});

it('blocks a redirect into loopback before connecting', function (): void {
    Http::fake([
        'http://a.test/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin']),
        '*' => Http::response('secret'),
    ]);

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test/start'));

    expect($result)->toBeInstanceOf(FetchFailure::class)
        ->and($result->reason)->toBe('blocked');
    Http::assertSentCount(1);
});

it('resolves relative redirect locations', function (): void {
    Http::fake([
        'http://a.test/start' => Http::response('', 301, ['Location' => '/moved?x=1']),
        'http://a.test/moved*' => Http::response('moved'),
    ]);

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test/start'));

    expect($result)->toBeInstanceOf(FetchedPage::class)
        ->and((string) $result->effectiveUrl)->toBe('http://a.test/moved?x=1');
});

it('gives up after the redirect limit', function (): void {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'http://a.test/loop'])]);

    $result = publicFetcher(['max_redirects' => 2])->fetch(Url::fromUserInput('http://a.test/start'));

    expect($result)->toBeInstanceOf(FetchFailure::class)
        ->and($result->reason)->toBe('too_many_redirects');
    Http::assertSentCount(3);
});

it('rejects ports outside the allow list', function (): void {
    Http::fake();

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test:6379/'));

    expect($result)->toBeInstanceOf(FetchFailure::class)->and($result->reason)->toBe('blocked');
    Http::assertNothingSent();
});

it('refuses bodies over the size limit', function (): void {
    Http::fake(['*' => Http::response(str_repeat('a', 2048))]);

    $result = publicFetcher(['max_bytes' => 1024])->fetch(Url::fromUserInput('http://a.test/'));

    expect($result)->toBeInstanceOf(FetchFailure::class)->and($result->reason)->toBe('too_large');
});

it('refuses a declared content length over the limit', function (): void {
    Http::fake(['*' => Http::response('small', 200, ['Content-Length' => '999999'])]);

    $result = publicFetcher(['max_bytes' => 1024])->fetch(Url::fromUserInput('http://a.test/'));

    expect($result)->toBeInstanceOf(FetchFailure::class)->and($result->reason)->toBe('too_large');
});

it('reports http errors with their status', function (): void {
    Http::fake(['*' => Http::response('gone', 404)]);

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test/'));

    expect($result)->toBeInstanceOf(FetchFailure::class)
        ->and($result->reason)->toBe('http_error')
        ->and($result->status)->toBe(404);
});

it('turns connection errors into failures', function (): void {
    Http::fake(fn (): never => throw new ConnectionException('cURL error 28: Operation timed out'));

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test/'));

    expect($result)->toBeInstanceOf(FetchFailure::class)->and($result->reason)->toBe('timeout');
});

it('decodes the body to utf-8', function (): void {
    Http::fake(['*' => Http::response(mb_convert_encoding('<p>Grüße</p>', 'ISO-8859-1', 'UTF-8'), 200, ['Content-Type' => 'text/html; charset=ISO-8859-1'])]);

    $result = publicFetcher()->fetch(Url::fromUserInput('http://a.test/'));

    expect($result)->toBeInstanceOf(FetchedPage::class)->and($result->body)->toBe('<p>Grüße</p>');
});

it('sends the user agent and extra headers', function (): void {
    Http::fake(['*' => Http::response('ok')]);

    publicFetcher(['user_agent' => 'TestAgent/1'])->fetch(
        Url::fromUserInput('http://a.test/'),
        new FetchOptions(headers: ['X-Test' => '1']),
    );

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', 'TestAgent/1')
        && $request->hasHeader('X-Test', '1'));
});

it('lets the options override the user agent', function (): void {
    Http::fake(['*' => Http::response('ok')]);

    publicFetcher()->fetch(Url::fromUserInput('http://a.test/'), new FetchOptions(userAgent: 'Custom/2'));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', 'Custom/2'));
});

it('fetches many urls keyed by input key', function (): void {
    Http::fake([
        'http://a.test/*' => Http::response('A'),
        'http://b.test/*' => Http::response('', 302, ['Location' => 'http://c.test/end']),
        'http://c.test/*' => Http::response('C'),
        'http://d.test/*' => Http::response('nope', 500),
    ]);

    $results = publicFetcher()->fetchMany([
        'first' => Url::fromUserInput('http://a.test/1'),
        'second' => Url::fromUserInput('http://b.test/2'),
        'third' => Url::fromUserInput('http://d.test/3'),
    ]);

    expect(array_keys($results))->toBe(['first', 'second', 'third'])
        ->and($results['first'])->toBeInstanceOf(FetchedPage::class)
        ->and($results['first']->body)->toBe('A')
        ->and($results['second'])->toBeInstanceOf(FetchedPage::class)
        ->and((string) $results['second']->effectiveUrl)->toBe('http://c.test/end')
        ->and($results['third'])->toBeInstanceOf(FetchFailure::class);
});

it('blocks private targets in fetch many without sending', function (): void {
    Http::fake();
    $fetcher = new GuzzleFetcher(new SsrfGuard(new FixedResolver(['10.0.0.1'])), new CharsetDecoder, (array) config('security'));

    $results = $fetcher->fetchMany(['x' => Url::fromUserInput('http://intranet.test/')]);

    expect($results['x'])->toBeInstanceOf(FetchFailure::class)->and($results['x']->reason)->toBe('blocked');
    Http::assertNothingSent();
});

it('is bound in the container', function (): void {
    expect(app(Fetcher::class))->toBeInstanceOf(GuzzleFetcher::class);
});

it('builds a page from inline html', function (): void {
    $page = FetchedPage::fromHtml('<p>hi</p>', Url::fromUserInput('https://x.test/a'));

    expect($page->body)->toBe('<p>hi</p>')
        ->and($page->status)->toBe(200)
        ->and((string) $page->effectiveUrl)->toBe('https://x.test/a')
        ->and($page->contentType)->toBe('text/html; charset=UTF-8');
});

it('returns binary bodies untouched in raw mode', function (): void {
    $bytes = "PK\x03\x04\x00\xFF\xFE\x01binary\x00";
    Http::fake(['*' => Http::response($bytes, 200, ['Content-Type' => 'application/zip'])]);

    $raw = publicFetcher()->fetch(Url::fromUserInput('https://a.test/x.zip'), new FetchOptions(raw: true));
    $decoded = publicFetcher()->fetch(Url::fromUserInput('https://a.test/x.zip'));

    expect($raw)->toBeInstanceOf(FetchedPage::class)
        ->and($raw->body)->toBe($bytes)
        ->and($decoded->body)->not->toBe($bytes);
});

it('inflates compressed bodies itself and refuses decompression bombs', function (): void {
    $bomb = gzencode(str_repeat('A', 5_000_000), 9);
    Http::fake([
        'bomb.test/*' => Http::response($bomb, 200, ['Content-Type' => 'text/html', 'Content-Encoding' => 'gzip']),
        'small.test/*' => Http::response(gzencode('<html>ok gzip</html>'), 200, ['Content-Type' => 'text/html', 'Content-Encoding' => 'gzip']),
        'deflate.test/*' => Http::response(gzcompress('<html>ok deflate</html>'), 200, ['Content-Type' => 'text/html', 'Content-Encoding' => 'deflate']),
        'zraw.test/*' => Http::response(gzdeflate('<html>ok raw</html>'), 200, ['Content-Type' => 'text/html', 'Content-Encoding' => 'deflate']),
        'corrupt.test/*' => Http::response('not gzip at all', 200, ['Content-Type' => 'text/html', 'Content-Encoding' => 'gzip']),
        'brotli.test/*' => Http::response('xx', 200, ['Content-Type' => 'text/html', 'Content-Encoding' => 'br']),
    ]);
    $fetcher = publicFetcher(['max_bytes' => 1_000_000]);

    $bombed = $fetcher->fetch(Url::fromUserInput('https://bomb.test/'));
    expect(strlen($bomb))->toBeLessThan(1_000_000)
        ->and($bombed)->toBeInstanceOf(FetchFailure::class)
        ->and($bombed->reason)->toBe('too_large')
        ->and($fetcher->fetch(Url::fromUserInput('https://small.test/'))->body)->toBe('<html>ok gzip</html>')
        ->and($fetcher->fetch(Url::fromUserInput('https://deflate.test/'))->body)->toBe('<html>ok deflate</html>')
        ->and($fetcher->fetch(Url::fromUserInput('https://zraw.test/'))->body)->toBe('<html>ok raw</html>')
        ->and($fetcher->fetch(Url::fromUserInput('https://corrupt.test/'))->reason)->toBe('decode_error')
        ->and($fetcher->fetch(Url::fromUserInput('https://brotli.test/'))->reason)->toBe('decode_error');
});

it('advertises only encodings it can bound and disables transparent decoding', function (): void {
    Http::fake(['*' => Http::response('<html>ok</html>')]);

    publicFetcher()->fetch(Url::fromUserInput('https://enc.test/'));

    Http::assertSent(fn (Request $request): bool => $request->header('Accept-Encoding') === ['gzip, deflate']);
});

it('follows a meta refresh redirect page like an http redirect', function (): void {
    Http::fake([
        'old.test/*' => Http::response('<!doctype html><html><head><title>Redirect</title><meta http-equiv="refresh" content="0; url=https://new.test/post"></head><body><a href="https://new.test/post">moved</a></body></html>', 200, ['Content-Type' => 'text/html']),
        'new.test/*' => Http::response('<html><body><article>The real article</article></body></html>', 200, ['Content-Type' => 'text/html']),
    ]);

    $page = publicFetcher()->fetch(Url::fromUserInput('https://old.test/2015/post.html'));

    expect($page)->toBeInstanceOf(FetchedPage::class)
        ->and((string) $page->effectiveUrl)->toBe('https://new.test/post')
        ->and((string) $page->requestedUrl)->toBe('https://old.test/2015/post.html')
        ->and($page->body)->toContain('The real article');
});

it('resolves relative and quoted meta refresh targets', function (): void {
    Http::fake([
        'rel.test/start' => Http::response("<meta http-equiv='Refresh' content='2;URL=\"/target\"'>", 200, ['Content-Type' => 'text/html']),
        'rel.test/target' => Http::response('<p>landed</p>', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(publicFetcher()->fetch(Url::fromUserInput('https://rel.test/start'))->body)->toBe('<p>landed</p>');
});

it('ignores slow auto-reload refreshes, large pages and non-html', function (): void {
    $reload = '<meta http-equiv="refresh" content="300; url=https://other.test/">';
    Http::fake([
        'reload.test/*' => Http::response($reload.'<p>news</p>', 200, ['Content-Type' => 'text/html']),
        'big.test/*' => Http::response('<meta http-equiv="refresh" content="0; url=https://other.test/">'.str_repeat('<p>article text</p>', 5000), 200, ['Content-Type' => 'text/html']),
        'json.test/*' => Http::response('{"a":"<meta http-equiv=\"refresh\" content=\"0; url=https://other.test/\">"}', 200, ['Content-Type' => 'application/json']),
        'other.test/*' => Http::response('<p>followed</p>', 200, ['Content-Type' => 'text/html']),
    ]);

    foreach (['https://reload.test/', 'https://big.test/', 'https://json.test/'] as $url) {
        expect((string) publicFetcher()->fetch(Url::fromUserInput($url))->effectiveUrl)->toBe($url);
    }
});

it('guards meta refresh targets and counts them as redirects', function (): void {
    Http::fake([
        'loop.test/*' => Http::response('<meta http-equiv="refresh" content="0; url=https://loop.test/again">', 200, ['Content-Type' => 'text/html']),
        'tolocal.test/*' => Http::response('<meta http-equiv="refresh" content="0; url=http://127.0.0.1/admin">', 200, ['Content-Type' => 'text/html']),
    ]);

    expect(publicFetcher()->fetch(Url::fromUserInput('https://loop.test/'))->reason)->toBe('too_many_redirects')
        ->and(publicFetcher()->fetch(Url::fromUserInput('https://tolocal.test/'))->reason)->toBe('blocked');
});
