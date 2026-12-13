<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\GenerateFeed\FeedSettings;
use App\Application\ManagePatterns\ImportPatterns;
use App\Domain\Extraction\ArticleExtractor;
use App\Domain\Extraction\Extractor;
use App\Domain\Extraction\MultiPageAssembler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Binds Domain ports that have Domain implementations, and the Application
 * layer's configuration objects.
 */
final class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ArticleExtractor::class, Extractor::class);

        $this->app->bind(MultiPageAssembler::class, fn (Application $app): MultiPageAssembler => new MultiPageAssembler(
            $app->make(ArticleExtractor::class),
            max(1, config()->integer('security.max_pages')),
        ));

        $this->app->bind(FeedSettings::class, fn (): FeedSettings => FeedSettings::fromConfig([...config()->array('fulltext'), 'request_budget' => config('security.request_budget')]));
        $this->app->bind(ImportPatterns::class, fn (): ImportPatterns => new ImportPatterns(config()->string('site-patterns.standard_path')));
    }
}
