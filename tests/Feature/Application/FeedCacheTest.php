<?php

declare(strict_types=1);

use App\Application\GenerateFeed\GenerateFeedCommand;
use App\Application\GenerateFeed\GenerateFeedHandler;
use App\Domain\Cache\FeedCache;
use App\Domain\Feed\Enclosure;
use App\Domain\Feed\Feed;
use App\Domain\Feed\FeedImage;
use App\Domain\Feed\FeedItem;
use App\Domain\Feed\MediaThumbnail;
use App\Domain\Url\HostResolver;
use App\Http\Controllers\Concerns\SetsCacheHeaders;
use App\Http\Requests\FeedRequest;
use App\Infrastructure\Cache\FeedCodec;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Tests\Support\FixedResolver;

beforeEach(function (): void {
    $this->app->instance(HostResolver::class, new FixedResolver(['93.184.216.34']));
    $empty = sys_get_temp_dir().'/ftr-empty-patterns';
    is_dir($empty) || mkdir($empty);
    config([
        'site-patterns.standard_path' => $empty,
        'site-patterns.custom_path' => $empty,
        'fulltext.cache.enabled' => true,
        'fulltext.cache.ttl' => 600,
    ]);
});

function cachedRun(array $input, string $self = 'https://ftr.test/feed?url=x'): Feed
{
    return app(GenerateFeedHandler::class)->handle(new GenerateFeedCommand(FeedRequest::fromArray($input), $self))->feed;
}

function sampleFeed(): Feed
{
    return new Feed('T', 'D', 'https://x.test/', new FeedImage('https://x.test/i.png', 'T', 'https://x.test/'), 30, 'https://self', 'https://x.test/feed', [
        new FeedItem('Item', 'https://x.test/1', '<p>c</p>', 'e', 'A', new DateTimeImmutable('2026-01-02T03:04:05+02:00'), 'https://x.test/1b', 'en', 'native-ad', ['c1'], [new Enclosure('https://x.test/a.mp3', 'audio/mpeg', 12)], 'g', new MediaThumbnail('https://x.test/t.jpg', 10, 20)),
        new FeedItem('Bare', 'https://x.test/2', '', null, null, null, null, null, null, [], [], null),
    ]);
}

it('serves a cached feed without refetching', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    $first = cachedRun(['url' => 'https://x.test/a']);
    $second = cachedRun(['url' => 'https://x.test/a']);

    Http::assertSentCount(1);
    expect($second)->toEqual($first);
});

it('replaces the self link of a cached feed', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    cachedRun(['url' => 'https://x.test/a'], 'https://ftr.test/makefulltextfeed.php?url=a');

    expect(cachedRun(['url' => 'https://x.test/a'], 'https://ftr.test/feed?url=a')->selfUrl)->toBe('https://ftr.test/feed?url=a');
});

it('does not cache empty page results', function (): void {
    Http::fake(['x.test/*' => Http::response('<html></html>')]);

    cachedRun(['url' => 'https://x.test/a', 'accept' => 'html']);
    cachedRun(['url' => 'https://x.test/a', 'accept' => 'html']);

    Http::assertSentCount(2);
});

it('does not cache failed inputs', function (): void {
    Http::fake(['x.test/*' => Http::response('', 500)]);

    cachedRun(['url' => 'https://x.test/feed']);
    cachedRun(['url' => 'https://x.test/feed']);

    Http::assertSentCount(2);
});

it('does not cache when caching is disabled', function (): void {
    config(['fulltext.cache.enabled' => false]);
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    cachedRun(['url' => 'https://x.test/a']);
    cachedRun(['url' => 'https://x.test/a']);

    Http::assertSentCount(2);
});

it('round-trips a feed through the codec', function (): void {
    $codec = new FeedCodec;

    expect($codec->decode($codec->encode(sampleFeed())))->toEqual(sampleFeed());
});

it('treats a corrupt cache entry as a miss', function (): void {
    expect(new FeedCodec()->decode('{"nope": true'))->toBeNull()
        ->and(new FeedCodec()->decode('{"title": 5}'))->toBeNull();
});

it('stores, forgets and flushes through the cache port', function (): void {
    $cache = app(FeedCache::class);
    $cache->put('k1', sampleFeed(), 60);
    $cache->put('k2', sampleFeed(), 60);

    expect($cache->get('k1'))->toEqual(sampleFeed());

    $cache->forget('k1');
    expect($cache->get('k1'))->toBeNull()->and($cache->get('k2'))->not->toBeNull();

    $cache->flush();
    expect($cache->get('k2'))->toBeNull();
});

it('survives a serializing cache store', function (): void {
    config(['cache.default' => 'file', 'cache.stores.file.path' => sys_get_temp_dir().'/ftr-cache-'.bin2hex(random_bytes(4))]);
    $cache = app(FeedCache::class);
    $cache->put('k', sampleFeed(), 60);

    expect($cache->get('k'))->toEqual(sampleFeed());
    $cache->flush();
});

final class CacheHeadersProbe
{
    use SetsCacheHeaders;

    public function respond(Request $request, Feed $feed, string $body, int $ttl): Response
    {
        return $this->cacheable($request, new Response($body, 200, ['Content-Type' => 'text/xml']), $feed, $ttl);
    }
}

it('sets etag, last-modified and cache headers', function (): void {
    $response = new CacheHeadersProbe()->respond(Request::create('/feed'), sampleFeed(), '<rss/>', 600);

    expect($response->headers->get('ETag'))->toBe('"'.sha1('<rss/>').'"')
        ->and($response->headers->get('Last-Modified'))->toBe('Fri, 02 Jan 2026 01:04:05 GMT')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=600')->toContain('public')
        ->and($response->headers->has('Expires'))->toBeTrue();
});

it('answers 304 to a matching If-None-Match', function (): void {
    $request = Request::create('/feed', server: ['HTTP_IF_NONE_MATCH' => '"'.sha1('<rss/>').'"']);
    $response = new CacheHeadersProbe()->respond($request, sampleFeed(), '<rss/>', 600);

    expect($response->getStatusCode())->toBe(304)->and($response->getContent())->toBe('');
});

it('answers 304 to a fresh If-Modified-Since', function (): void {
    $request = Request::create('/feed', server: ['HTTP_IF_MODIFIED_SINCE' => 'Sat, 03 Jan 2026 00:00:00 GMT']);

    expect(new CacheHeadersProbe()->respond($request, sampleFeed(), '<rss/>', 600)->getStatusCode())->toBe(304);
});

it('sends no-cache headers when the ttl is zero', function (): void {
    $response = new CacheHeadersProbe()->respond(Request::create('/feed'), sampleFeed(), '<rss/>', 0);

    expect($response->headers->get('Cache-Control'))->toContain('no-cache');
});
