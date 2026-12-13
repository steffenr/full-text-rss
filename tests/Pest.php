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

/**
 * Zip archive bytes with the given entry name => content pairs.
 *
 * @param  array<string, string>  $entries
 */
function zipWith(array $entries): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'ftr-zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

/**
 * A persisted admin session (file driver in a temp dir) and its cookie value,
 * for routes that load sessions only from an incoming cookie.
 */
function adminSessionCookieValue(): string
{
    $sessions = sys_get_temp_dir().'/ftr-sessions-'.bin2hex(random_bytes(4));
    mkdir($sessions);
    config(['session.driver' => 'file', 'session.files' => $sessions]);
    $store = app('session')->driver();
    $store->put((string) config('admin.session_key'), true);
    $store->save();
    app('session')->forgetDrivers();

    return $store->getId();
}
