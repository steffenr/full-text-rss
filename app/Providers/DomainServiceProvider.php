<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Extraction\ArticleExtractor;
use App\Domain\Extraction\Extractor;
use Illuminate\Support\ServiceProvider;

/**
 * Binds Domain ports that have Domain implementations.
 */
final class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ArticleExtractor::class, Extractor::class);
    }
}
