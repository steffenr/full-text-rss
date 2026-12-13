<?php

declare(strict_types=1);

use App\Application\ManagePatterns\ImportPatterns;
use App\Infrastructure\Patterns\PatternImportError;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    isolateNetwork();
    $root = sys_get_temp_dir().'/ftr-import-'.bin2hex(random_bytes(4));
    mkdir($root.'/standard', 0775, true);
    mkdir($root.'/custom', 0775, true);
    file_put_contents($root.'/standard/old.example.org.txt', "body: //div\n");
    file_put_contents($root.'/standard/same.example.org.txt', "body: //same\n");
    file_put_contents($root.'/standard/edit.example.org.txt', "body: //before\n");
    file_put_contents($root.'/custom/edit.example.org.txt', "title: //h2\n");
    config([
        'site-patterns.standard_path' => $root.'/standard',
        'site-patterns.custom_path' => $root.'/custom',
        'site-patterns.upstream_archive' => 'https://archive.test/master.zip',
    ]);
    register_shutdown_function(static fn (): bool => new Filesystem()->deleteDirectory($root));
    $this->root = $root;
});

function upstreamArchive(): string
{
    return zipWith([
        'ftr-site-config-master/' => '',
        'ftr-site-config-master/example.com.txt' => 'body: //main',
        'ftr-site-config-master/same.example.org.txt' => "body: //same\n",
        'ftr-site-config-master/edit.example.org.txt' => "body: //after\n",
        'ftr-site-config-master/README.md' => '# readme',
        'ftr-site-config-master/LICENSE.txt' => 'licence text',
        'ftr-site-config-master/bad name!.txt' => 'body: //x',
        'ftr-site-config-master/.github/workflow.txt' => 'nested',
    ]);
}

it('shows the import page with its source', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns/import')
        ->assertOk()
        ->assertSee('https://archive.test/master.zip')
        ->assertSee('ftr-site-config');
});

it('previews and applies an imported archive', function (): void {
    Http::fake(['archive.test/*' => Http::response(upstreamArchive(), 200, ['Content-Type' => 'application/zip'])]);

    $this->actingAsAdmin()->post('/admin/patterns/import/preview')
        ->assertOk()
        ->assertSee('example.com')
        ->assertSee('edit.example.org')
        ->assertSee('old.example.org')
        ->assertSee('bad name!.txt');

    $this->actingAsAdmin()->post('/admin/patterns/import/apply')->assertRedirect(route('admin.patterns.index'))->assertSessionHas('status');

    $standard = $this->root.'/standard';
    expect(file_get_contents($standard.'/example.com.txt'))->toBe('body: //main')
        ->and(file_get_contents($standard.'/edit.example.org.txt'))->toBe("body: //after\n")
        ->and(file_exists($standard.'/old.example.org.txt'))->toBeFalse()
        ->and(file_exists($standard.'/license.txt'))->toBeFalse()
        ->and(file_exists($standard.'/workflow.txt'))->toBeFalse()
        ->and(file_get_contents($this->root.'/custom/edit.example.org.txt'))->toBe("title: //h2\n")
        ->and(json_decode((string) file_get_contents($standard.'/version.json'), true))->toHaveKeys(['hash', 'source', 'imported_at']);
});

it('builds an exact diff', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'zip');
    file_put_contents($path, upstreamArchive());

    $diff = app(ImportPatterns::class)->preview($path);

    expect($diff->added)->toBe(['example.com'])
        ->and($diff->changed)->toBe(['edit.example.org'])
        ->and($diff->removed)->toBe(['old.example.org'])
        ->and($diff->unchanged)->toBe(1)
        ->and(array_keys($diff->skipped))->toBe(['LICENSE.txt', 'bad name!.txt'])
        ->and($diff->manifestHash)->toBe(hash_file('sha256', $path));
});

it('refuses archives with traversal paths', function (): void {
    Http::fake(['archive.test/*' => Http::response(zipWith(['../evil.txt' => 'x']), 200)]);

    $this->actingAsAdmin()->post('/admin/patterns/import/preview')->assertSessionHasErrors('archive');
    expect(file_exists(dirname($this->root).'/evil.txt'))->toBeFalse();
});

it('refuses oversized entries and non-zip payloads', function (string $bytes): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'zip');
    file_put_contents($path, $bytes);

    expect(fn () => app(ImportPatterns::class)->preview($path))->toThrow(PatternImportError::class);
})->with([
    'entry over 256 KB' => fn (): string => zipWith(['big.example.com.txt' => str_repeat('a', 256 * 1024 + 1)]),
    'not a zip' => fn (): string => '<html>nope</html>',
    'absolute path' => fn (): string => zipWith(['/etc/x.txt' => 'body: //x']),
]);

it('reports a failed download', function (): void {
    Http::fake(['archive.test/*' => Http::response('', 404)]);

    $this->actingAsAdmin()->post('/admin/patterns/import/preview')->assertSessionHasErrors('archive');
});

it('refuses to apply without a preview', function (): void {
    $this->actingAsAdmin()->post('/admin/patterns/import/apply')->assertSessionHasErrors('archive');
});
