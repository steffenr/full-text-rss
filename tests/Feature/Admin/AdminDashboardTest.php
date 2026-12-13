<?php

declare(strict_types=1);

use App\Domain\Cache\FeedCache;
use App\Domain\Feed\Feed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'admin.password_hash' => Hash::make('secret'),
        'fulltext.api_keys' => ['top-secret-key'],
    ]);
});

it('logs in and shows masked diagnostics', function (): void {
    $this->post('/admin/login', ['username' => 'admin', 'password' => 'secret'])->assertRedirect('/admin');

    $this->get('/admin')
        ->assertOk()
        ->assertSee('PHP')
        ->assertSee(PHP_VERSION)
        ->assertSee('mbstring')
        ->assertSee('***')
        ->assertDontSee('top-secret-key')
        ->assertDontSee('secret');
});

it('reports writable paths', function (): void {
    $this->actingAsAdmin()->get('/admin')->assertOk()->assertSee('Writable')->assertSee(storage_path('framework/cache'));
});

it('shows the cache store', function (): void {
    $this->actingAsAdmin()->get('/admin/cache')->assertOk()->assertSee((string) config('cache.default'));
});

it('clears caches and redirects back', function (): void {
    $feeds = app(FeedCache::class);
    $feeds->put('k', new Feed('T', '', null, null, null, 's', 's', []), 60);
    Cache::put('other', 'value', 60);

    $this->actingAsAdmin()->post('/admin/cache/clear', ['scope' => 'feeds'])->assertRedirect()->assertSessionHas('status');
    expect($feeds->get('k'))->toBeNull()->and(Cache::get('other'))->toBe('value');

    $this->actingAsAdmin()->post('/admin/cache/clear', ['scope' => 'all'])->assertRedirect();
    expect(Cache::get('other'))->toBeNull();
});

it('lets admins see diagnostics when debug is admin-only', function (): void {
    isolateNetwork();
    config(['fulltext.debug' => 'admin']);
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);
    $url = '/makefulltextfeed.php?debug=1&url='.urlencode('https://x.test/a');

    $this->get($url)->assertSee('<rss', false);
    $this->withCookie((string) config('session.cookie'), adminSessionCookieValue())->get($url)->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
});
