<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Url\UrlPolicy;
use App\Http\Responses\PlainTextError;
use App\Http\Support\ApiKeys;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * `fulltext.rate_limit`: requests per minute per client IP on the feed and
     * extract endpoints; 0 disables limiting.
     *
     * Layouts get `$theme`: the colour theme the visitor picked (`light` or
     * `dark`), or null to follow the system setting. Rendering it on the server
     * avoids a flash of the wrong theme without an inline script.
     */
    public function boot(): void
    {
        View::composer(['layouts.app', 'layouts.admin'], static function (ViewContract $view): void {
            $theme = request()->cookie('theme');

            $view->with('theme', in_array($theme, ['light', 'dark'], true) ? $theme : null);
        });

        RateLimiter::for('ftr-endpoints', static function (Request $request): Limit {
            $perMinute = config()->integer('fulltext.rate_limit');

            if ($perMinute <= 0) {
                return Limit::none();
            }

            return Limit::perMinute($perMinute)
                ->by((string) $request->ip())
                ->response(static fn (Request $request, array $headers): Response => PlainTextError::make('Too many requests. Try again later.', 429)->withHeaders($headers));
        });
    }

    /**
     * Request-facing policies are bound (not shared) so they always reflect
     * the current configuration.
     */
    public function register(): void
    {
        $this->app->bind(UrlPolicy::class, fn (): UrlPolicy => new UrlPolicy(
            self::strings(config()->array('fulltext.allowed_urls')),
            self::strings(config()->array('fulltext.blocked_urls')),
            config()->string('fulltext.blocked_message'),
        ));

        $this->app->bind(ApiKeys::class, fn (): ApiKeys => new ApiKeys(config()->array('fulltext.api_keys')));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }
}
