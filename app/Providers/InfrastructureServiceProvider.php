<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Cache\FeedCache;
use App\Domain\Extraction\LanguageDetector;
use App\Domain\Extraction\Sanitizer;
use App\Domain\Feed\FeedReader;
use App\Domain\Http\Fetcher;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\Url\HostResolver;
use App\Domain\Url\SsrfGuard;
use App\Domain\Url\UrlPolicy;
use App\Domain\Url\UrlResolver;
use App\Infrastructure\Cache\LaravelFeedCache;
use App\Infrastructure\Feed\LaminasFeedReader;
use App\Infrastructure\Http\CharsetDecoder;
use App\Infrastructure\Http\DnsHostResolver;
use App\Infrastructure\Http\GuzzleFetcher;
use App\Infrastructure\Http\ProxyRegistry;
use App\Infrastructure\Language\LanguageDetectorAdapter;
use App\Infrastructure\Patterns\FilesystemPatternRepository;
use App\Infrastructure\Sanitizer\HtmlSanitizerAdapter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds Domain ports to their Infrastructure adapters. Resolver and guard are
 * scoped so DNS answers are shared within one request and never across.
 */
final class InfrastructureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(HostResolver::class, DnsHostResolver::class);

        $this->app->scoped(SsrfGuard::class, fn (Application $app): SsrfGuard => new SsrfGuard(
            $app->make(HostResolver::class),
            config()->boolean('security.allow_private_networks'),
        ));

        $this->app->scoped(Fetcher::class, fn (Application $app): GuzzleFetcher => new GuzzleFetcher(
            $app->make(SsrfGuard::class),
            new CharsetDecoder,
            config()->array('security'),
            policy: $app->make(UrlPolicy::class),
        ));

        $this->app->singleton(ProxyRegistry::class, fn (): ProxyRegistry => new ProxyRegistry(
            array_filter(config()->array('fulltext.proxies'), is_string(...)),
            config()->boolean('fulltext.proxy'),
            config()->boolean('fulltext.allow_proxy_override'),
        ));

        $this->app->scoped(PatternRepository::class, fn (): FilesystemPatternRepository => new FilesystemPatternRepository(
            config()->string('site-patterns.standard_path'),
            config()->string('site-patterns.custom_path'),
            self::stringMap(config()->array('fulltext.fingerprints')),
        ));

        $this->app->singleton(FeedReader::class, fn (): LaminasFeedReader => new LaminasFeedReader(
            new UrlResolver,
            config()->integer('fulltext.hard_max_entries'),
        ));

        $this->app->bind(FeedCache::class, fn (Application $app): LaravelFeedCache => new LaravelFeedCache($app->make('cache.store')));

        $this->app->singleton(Sanitizer::class, HtmlSanitizerAdapter::class);
        $this->app->singleton(LanguageDetector::class, LanguageDetectorAdapter::class);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    private static function stringMap(array $values): array
    {
        $map = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $map[$key] = $value;
            }
        }

        return $map;
    }
}
