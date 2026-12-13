<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    isolateNetwork();
    Http::fake(['x.test/*' => Http::response(htmlFixture('metadata.html'))]);
});

it('returns the flat simple json shape from extract.php', function (): void {
    $this->get('/extract.php?url='.urlencode('https://x.test/a'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=UTF-8')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertJsonStructure(['title', 'excerpt', 'date', 'author', 'language', 'url', 'effective_url', 'domain', 'word_count', 'content', 'og_url', 'twitter_card'])
        ->assertJsonPath('url', 'https://x.test/a')
        ->assertJsonPath('domain', 'x.test');
});

it('fills open graph and twitter keys', function (): void {
    $json = $this->get('/extract?url='.urlencode('https://x.test/a'))->assertOk()->json();

    expect($json['og_title'])->not->toBeNull()
        ->and($json['twitter_card'])->not->toBeNull()
        ->and($json['excerpt'])->not->toBeNull();
});

it('extracts supplied html without fetching', function (): void {
    Http::fake();

    $this->post('/extract.php', ['url' => 'https://x.test/a', 'inputhtml' => htmlFixture('article.html')])
        ->assertOk()
        ->assertJsonPath('title', 'A Sample Article');

    Http::assertNothingSent();
});

it('rejects oversized input html', function (): void {
    $this->post('/extract.php', ['url' => 'https://x.test/a', 'inputhtml' => str_repeat('a', 2 * 1024 * 1024 + 1)])
        ->assertStatus(413)
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});

it('keeps unicode and slashes unescaped', function (): void {
    Http::fake(['article.test/*' => Http::response(htmlFixture('article.html'))]);

    expect($this->get('/extract.php?url='.urlencode('https://article.test/a'))->getContent())
        ->toContain('https://article.test/a')
        ->toContain('“typographic”');
});

it('supports jsonp on extract', function (): void {
    $this->get('/extract.php?callback=cb&url='.urlencode('https://x.test/a'))->assertOk()->assertSee('cb({', false);
});

it('returns the null payload when nothing can be extracted', function (): void {
    Http::fake(['down.test/*' => Http::response('', 500)]);

    $this->get('/extract.php?url='.urlencode('https://down.test/a'))
        ->assertOk()
        ->assertJsonPath('content', null)
        ->assertJsonPath('title', null);
});

it('answers a keyed post with inputhtml directly instead of redirecting', function (array $input): void {
    config(['fulltext.api_keys' => ['secret-one']]);

    $this->post('/extract.php', ['key' => 'secret-one', 'inputhtml' => htmlFixture('article.html'), ...$input])
        ->assertOk()
        ->assertJsonPath('title', 'A Sample Article');
})->with([
    'with url' => [['url' => 'https://x.test/a']],
    'without url' => [[]],
]);

it('still redirects a keyed get to the hashed form', function (): void {
    config(['fulltext.api_keys' => ['secret-one']]);

    $this->get('/extract.php?url='.urlencode('https://x.test/a').'&key=secret-one')
        ->assertRedirect()
        ->assertRedirectContains('hash=');
});
