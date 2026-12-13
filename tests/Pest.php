<?php

declare(strict_types=1);

use App\Domain\Url\HostResolver;
use Tests\Support\FixedResolver;
use Tests\TestCase;

pest()->extend(TestCase::class)->in(__DIR__);

/**
 * Contents of a file under tests/Fixtures/html (Pest's own fixture() returns a path).
 */
function htmlFixture(string $name): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/html/'.$name);
}

/**
 * Feature-test isolation for the fetch pipeline: every host resolves to a
 * public address (no real DNS) and no site patterns are loaded.
 */
function isolateNetwork(): void
{
    app()->instance(HostResolver::class, new FixedResolver(['93.184.216.34']));
    $empty = sys_get_temp_dir().'/ftr-empty-patterns';

    if (! is_dir($empty)) {
        mkdir($empty);
    }

    config(['site-patterns.standard_path' => $empty, 'site-patterns.custom_path' => $empty]);
}
