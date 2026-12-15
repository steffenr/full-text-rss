<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    isolateNetwork();
    Http::fake([
        'x.test/*' => Http::response(htmlFixture('article.html')),
        'empty.test/*' => Http::response('<html></html>'),
    ]);
});

it('renders the builder with all legacy options', function (): void {
    $response = $this->get('/')->assertOk()->assertSee('URL');

    foreach (['url', 'max', 'links', 'images', 'summary', 'format', 'lang', 'xss', 'exc', 'parser', 'use_effective_url', 'use_extracted_title', 'debug'] as $name) {
        $response->assertSee('name="'.$name.'"', false);
    }

    $response->assertSee('action="'.route('builder.result').'"', false)
        ->assertSee('formaction="'.route('feed.modern').'"', false)
        ->assertSee(Vite::asset('resources/css/app.css'), false);
});

it('renders the saved feed controls', function (): void {
    $this->get('/')->assertOk()
        ->assertSee('x-data="presets(', false)
        ->assertSee('Saved feeds')
        ->assertSee('Save as preset')
        ->assertSee(route('help').'#presets', false)
        ->assertSee('u0022feedUrl', false)
        ->assertSee('u0022url', false)
        ->assertSee('role="status"', false)
        ->assertSee('x-text="notice"', false);
});

it('has no access key field', function (): void {
    $this->get('/')->assertOk()
        ->assertDontSee('Access key')
        ->assertDontSee('name="key"', false)
        ->assertDontSee('u0022key', false)
        ->assertSee('u0022parameters', false);

    $this->get(route('help'))->assertOk()->assertDontSee('access key', false);
});

it('labels every form control', function (): void {
    $html = $this->get('/')->getContent();
    preg_match_all('/<(?:input|select)\b[^>]*\bid="([^"]+)"/', (string) $html, $ids);

    expect($ids[1])->not->toBeEmpty();

    foreach ($ids[1] as $id) {
        expect($html)->toContain('for="'.$id.'"');
    }
});

it('has no inline scripts', function (): void {
    expect($this->get('/')->getContent())->not->toMatch('/<script(?![^>]*\bsrc=)[^>]*>/');
});

it('renders a preview, rss and json tab for a result', function (): void {
    $this->get('/preview?url='.urlencode('https://x.test/a'))
        ->assertOk()
        ->assertSee('A Sample Article')
        ->assertSee('data-tab="preview"', false)
        ->assertSee('data-tab="rss"', false)
        ->assertSee('data-tab="json"', false)
        ->assertSee('&lt;rss version=&quot;2.0&quot;', false)
        ->assertSee('First paragraph', false)
        ->assertSee(route('feed.modern').'?url=https%3A%2F%2Fx.test%2Fa', false);
});

it('shows item status details', function (): void {
    $this->get('/preview?url='.urlencode('https://x.test/a'))
        ->assertSee('x.test')
        ->assertSee('words')
        ->assertSee('en');

    $this->get('/preview?url='.urlencode('https://empty.test/a'))
        ->assertOk()
        ->assertSee('Failed');
});

it('offers a debug tab only when debugging is permitted', function (): void {
    config(['fulltext.debug' => false]);
    $this->get('/preview?url='.urlencode('https://x.test/a'))->assertDontSee('data-tab="debug"', false);

    config(['fulltext.debug' => 'user']);
    $this->get('/preview?url='.urlencode('https://x.test/a'))->assertSee('data-tab="debug"', false)->assertSee('input: fetched', false);
});

it('escapes extracted content in the code tabs', function (): void {
    $html = $this->get('/preview?url='.urlencode('https://x.test/a'))->getContent();

    expect($html)->toContain('&lt;p&gt;First paragraph');
});

it('returns to the form with an error for bad input', function (): void {
    $this->get('/preview')->assertStatus(422)->assertSee('No URL supplied')->assertSee('name="url"', false);
    $this->get('/preview?url='.urlencode('ftp://x'))->assertStatus(422)->assertSee('Invalid URL supplied');
});

it('keeps submitted values in the form', function (): void {
    $this->get('/preview?url='.urlencode('ftp://x').'&max=7')->assertSee('value="ftp://x"', false)->assertSee('value="7"', false);
});

it('creates preset ids without needing a secure context', function (): void {
    $script = (string) file_get_contents(resource_path('js/app.js'));

    // crypto.randomUUID is undefined over plain HTTP, so it may only be
    // called behind a feature check, with getRandomValues as the fallback.
    expect(substr_count($script, 'crypto.randomUUID()'))->toBe(1)
        ->and($script)->toContain("typeof crypto.randomUUID === 'function'")
        ->and($script)->toContain('crypto.getRandomValues')
        ->and($script)->toContain('id: newId()');
});
