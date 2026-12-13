<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    isolateNetwork();
    config(['fulltext.api_keys' => ['secret-one', 'secret-two'], 'fulltext.cache.ttl' => 600]);
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);
});

function feedUrl(string $query = '', string $path = '/makefulltextfeed.php'): string
{
    return $path.'?url='.urlencode('https://x.test/a').($query === '' ? '' : '&'.$query);
}

it('returns rss by default and json on request', function (): void {
    $this->get(feedUrl())
        ->assertOk()
        ->assertHeader('Content-Type', 'text/xml; charset=UTF-8')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertSee('<rss version="2.0"', false)
        ->assertSee('First paragraph', false);

    $this->get(feedUrl('format=json'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
        ->assertJsonPath('rss.channel.item.title', 'A Sample Article');
});

it('answers on the modern alias and with POST', function (): void {
    $this->get(feedUrl(path: '/feed'))->assertOk()->assertSee('<rss version="2.0"', false);
    $this->post('/makefulltextfeed.php', ['url' => 'https://x.test/a'])->assertOk()->assertSee('<rss', false);
});

it('uses the called path for the self link', function (): void {
    $this->get(feedUrl(path: '/feed'))->assertSee('/feed?url=https%3A%2F%2Fx.test%2Fa', false);
    $this->get(feedUrl())->assertSee('/makefulltextfeed.php?url=https%3A%2F%2Fx.test%2Fa', false);
});

it('wraps jsonp and rejects bad callbacks', function (): void {
    $this->get(feedUrl('format=json&callback=cb.fn'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
        ->assertSee('cb.fn({', false);

    $this->get(feedUrl('format=json&callback=alert(1)'))->assertStatus(400)->assertSee('Invalid JSONP callback');
});

it('ignores callback without json format', function (): void {
    $this->get(feedUrl('callback=cb'))->assertOk()->assertSee('<rss', false);
});

it('rejects invalid and blocked urls with plain text', function (): void {
    config(['fulltext.blocked_urls' => ['evil.test']]);

    $this->get('/makefulltextfeed.php?url='.urlencode('ftp://x.test/a'))->assertStatus(400)->assertSee('Invalid URL supplied');
    $this->get('/makefulltextfeed.php?url='.urlencode('https://evil.test/a'))
        ->assertStatus(403)
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('URL blocked', false);
});

it('accepts legacy url aliases', function (): void {
    $this->get('/makefulltextfeed.php?url=x.test/a')->assertOk();
    $this->get('/makefulltextfeed.php?url='.urlencode('sec://x.test/a'))->assertOk();
});

it('refuses when the service is disabled', function (): void {
    config(['fulltext.enabled' => false]);

    $this->get(feedUrl())->assertStatus(503)->assertSee('disabled');
});

it('requires a key when configured', function (): void {
    config(['fulltext.key_required' => true]);

    $this->get(feedUrl())->assertStatus(403)->assertSee('key', false);
    $this->get(feedUrl('key=wrong'))->assertStatus(403);
});

it('redirects a plaintext key to its hashed form', function (): void {
    $hash = hash_hmac('sha256', 'https://x.test/a', 'secret-two');

    $this->get(feedUrl('key=secret-two'))
        ->assertRedirect()
        ->assertRedirectContains('key=1')
        ->assertRedirectContains('hash='.$hash);
});

it('accepts a plaintext key without redirect and hides it in the self link', function (): void {
    $response = $this->get(feedUrl('key=secret-one&key_redirect=0'))->assertOk();

    expect($response->getContent())->not->toContain('secret-one')->toContain('hash='.hash_hmac('sha256', 'https://x.test/a', 'secret-one'));
});

it('accepts the hmac form of a hashed key too', function (): void {
    config(['fulltext.message_prepend' => '<p>Upgrade!</p>']);
    $hash = hash_hmac('sha256', 'https://x.test/a', 'secret-one');

    $this->get(feedUrl('key=0&hash='.$hash))->assertOk()->assertDontSee('Upgrade!', false);
});

it('accepts a hashed key and applies the key tier', function (): void {
    config(['fulltext.message_prepend' => '<p>Upgrade!</p>']);
    $hash = sha1('secret-one'.'https://x.test/a');

    $this->get(feedUrl('key=0&hash='.$hash))->assertOk()->assertDontSee('Upgrade!', false);
    $this->get(feedUrl('key=0&hash=bad'))->assertOk()->assertSee('Upgrade!', false);
});

it('never 500s on junk parameters', function (string $query): void {
    expect($this->get(feedUrl($query))->getStatusCode())->toBeLessThan(500);
})->with(['max=abc', 'links=weird', 'format=xml', 'lang=99', 'parser=nope', 'xss=maybe', 'url[]=x', 'key[]=a', 'callback[]=x&format=json', 'debug=weird', 'accept=nonsense', 'max=-5', 'max=99999999999999999999']);

it('rejects an array url as missing', function (): void {
    $this->get('/makefulltextfeed.php?url[]=x')->assertStatus(400)->assertSee('No URL supplied');
});

it('serves conditional responses', function (): void {
    $first = $this->get(feedUrl())->assertOk();
    $etag = $first->headers->get('ETag');

    expect($etag)->not->toBeNull()
        ->and($first->headers->get('Cache-Control'))->toContain('max-age=600');

    $this->get(feedUrl(), ['If-None-Match' => (string) $etag])->assertStatus(304);
});

it('outputs text diagnostics in debug mode when allowed', function (): void {
    config(['fulltext.debug' => 'user']);

    $this->get(feedUrl('debug=1'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('input: fetched https://x.test/a', false);

    $this->get(feedUrl('debug=rawhtml'))->assertOk()->assertSee('<nav><a href="/">Home</a>', false);
    $this->get(feedUrl('debug=parsedhtml'))->assertOk()->assertSee('<article id="main">', false);
});

it('ignores debug when disabled', function (): void {
    config(['fulltext.debug' => false]);

    $this->get(feedUrl('debug=1'))->assertOk()->assertSee('<rss', false);
});

it('adds cors headers when enabled', function (): void {
    $this->get(feedUrl())->assertHeaderMissing('Access-Control-Allow-Origin');

    config(['fulltext.cors' => true]);
    $this->get(feedUrl())->assertHeader('Access-Control-Allow-Origin', '*');
});

it('sends no cookies with public responses', function (string $path): void {
    $response = $this->get(feedUrl('', $path));

    $response->assertOk();
    expect($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('Set-Cookie'))->toBeFalse();
})->with(['/makefulltextfeed.php', '/extract.php', '/feed']);

it('reads an existing admin session cookie for debug=admin', function (): void {
    config(['fulltext.debug' => 'admin']);
    $id = adminSessionCookieValue();

    $this->get(feedUrl('debug=1'))->assertHeader('Content-Type', 'text/xml; charset=UTF-8');
    $this->withCookie((string) config('session.cookie'), $id)
        ->get(feedUrl('debug=1'))
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});

it('rate limits feed and extract requests per client when configured', function (): void {
    config(['fulltext.rate_limit' => 2]);
    RateLimiter::clear('ftr-endpoints');

    $this->get(feedUrl())->assertOk();
    $this->get(feedUrl('', '/extract.php'))->assertOk();
    $this->get(feedUrl())
        ->assertStatus(429)
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('Retry-After');
    $this->get('/health')->assertOk();
});

it('rate limits the builder preview too', function (): void {
    config(['fulltext.rate_limit' => 1]);
    RateLimiter::clear('ftr-endpoints');

    $this->get('/preview')->assertStatus(422);
    $this->get('/preview')->assertStatus(429);
});

it('does not rate limit when the limit is zero', function (): void {
    config(['fulltext.rate_limit' => 0]);

    foreach (range(1, 5) as $attempt) {
        $this->get(feedUrl())->assertOk();
    }
});
