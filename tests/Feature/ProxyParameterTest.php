<?php

declare(strict_types=1);

use App\Domain\Http\FetchedPage;
use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchOptions;
use App\Domain\Url\Url;
use App\Infrastructure\Http\ProxyRegistry;

/**
 * Records the proxy of every fetch and answers with an article page.
 */
final class ProxyRecordingFetcher implements Fetcher
{
    /** @var list<?string> */
    public array $proxies = [];

    public function fetch(Url $url, FetchOptions $options = new FetchOptions): FetchedPage
    {
        $this->proxies[] = $options->proxy;

        return FetchedPage::fromHtml(htmlFixture('article.html'), $url);
    }

    public function fetchMany(array $urls, FetchOptions $options = new FetchOptions): array
    {
        return array_map(fn (Url $url): FetchedPage => $this->fetch($url, $options), $urls);
    }
}

beforeEach(function (): void {
    isolateNetwork();
    $this->fetcher = new ProxyRecordingFetcher;
    app()->instance(Fetcher::class, $this->fetcher);
});

it('never forwards a user-supplied proxy url', function (string $proxy): void {
    app()->instance(ProxyRegistry::class, new ProxyRegistry([], true, true));

    $this->get('/extract.php?url='.urlencode('https://x.test/a').'&proxy='.urlencode($proxy))->assertOk();

    expect($this->fetcher->proxies)->not->toBeEmpty()->each->toBeNull();
})->with(['http://127.0.0.1:8767', 'http://169.254.169.254', '1']);

it('lets a request pick only operator-configured proxies', function (): void {
    app()->instance(ProxyRegistry::class, new ProxyRegistry(['corp' => 'http://proxy.corp:3128'], false, true));

    $this->get('/extract.php?url='.urlencode('https://x.test/a').'&proxy=corp')->assertOk();
    expect($this->fetcher->proxies)->each->toBe('http://proxy.corp:3128');
});
