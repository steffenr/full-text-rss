<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Url\UrlPolicy;
use App\Http\Support\ApiKeys;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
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
