<?php

declare(strict_types=1);

use App\Domain\SitePattern\PatternParseError;
use App\Domain\Url\Url;
use App\Infrastructure\Patterns\FilesystemPatternRepository;
use Illuminate\Filesystem\Filesystem;

/**
 * @param  array<string, string>  $standard  file name => content
 * @param  array<string, string>  $custom
 * @param  array<string, string>  $fingerprints
 */
function patternsRepo(array $standard, array $custom = [], array $fingerprints = []): FilesystemPatternRepository
{
    $files = new Filesystem;
    $root = sys_get_temp_dir().'/ftr-patterns-'.bin2hex(random_bytes(6));

    foreach (['standard' => $standard, 'custom' => $custom] as $dir => $entries) {
        $files->ensureDirectoryExists($root.'/'.$dir);

        foreach ($entries as $name => $content) {
            $files->put($root.'/'.$dir.'/'.$name, $content);
        }
    }

    register_shutdown_function(static fn (): bool => $files->deleteDirectory($root));

    return new FilesystemPatternRepository($root.'/standard', $root.'/custom', $fingerprints);
}

it('merges custom over standard and exact over wildcard', function (): void {
    $repo = patternsRepo(['example.com.txt' => 'body: //main', '*.example.com.txt' => 'title: //h1']);
    $pattern = $repo->resolve(Url::fromUserInput('https://news.example.com/a'));

    expect($pattern->body)->toBe(['//main'])->and($pattern->title)->toBe(['//h1']);
});

it('appends global and skips it when autodetect is off', function (): void {
    $repo = patternsRepo(['global.txt' => 'strip: //nav', 'example.com.txt' => 'autodetect_on_failure: no']);

    expect($repo->resolve(Url::fromUserInput('https://example.com/a'))->strip)->toBe([]);
});

it('appends global by default', function (): void {
    $repo = patternsRepo(['global.txt' => 'strip: //nav', 'example.com.txt' => 'strip: //aside']);

    expect($repo->resolve(Url::fromUserInput('https://example.com/a'))->strip)->toBe(['//aside', '//nav']);
});

it('lets custom directives win over standard ones', function (): void {
    $repo = patternsRepo(
        ['example.com.txt' => "title: //h1\nprune: yes"],
        ['example.com.txt' => "title: //h2\nprune: no"],
    );
    $pattern = $repo->resolve(Url::fromUserInput('https://www.example.com/a'));

    expect($pattern->title)->toBe(['//h2', '//h1'])->and($pattern->prune)->toBeFalse();
});

it('supports upstream leading-dot wildcard files', function (): void {
    $repo = patternsRepo(['.example.com.txt' => 'body: //div[@id="story"]']);

    expect($repo->resolve(Url::fromUserInput('https://blog.example.com/a'))->body)->toBe(['//div[@id="story"]'])
        ->and($repo->resolve(Url::fromUserInput('https://example.com/a'))->body)->toBe(['//div[@id="story"]']);
});

it('falls back to a fingerprint when no host pattern exists', function (): void {
    $repo = patternsRepo(
        ['fingerprint.blogspot.com.txt' => 'body: //div[@class="post-body"]'],
        [],
        ['<meta content="blogger" name="generator"' => 'fingerprint.blogspot.com'],
    );
    $html = '<html><head><meta content="blogger" name="generator"/></head><body></body></html>';

    expect($repo->resolve(Url::fromUserInput('https://someblog.test/a'), $html)->body)->toBe(['//div[@class="post-body"]']);
});

it('only searches the first 8 KB for fingerprints', function (): void {
    $repo = patternsRepo(['fp.test.txt' => 'body: //x'], [], ['GENERATOR-MARK' => 'fp.test']);
    $html = str_repeat(' ', 9000).'GENERATOR-MARK';

    expect($repo->resolve(Url::fromUserInput('https://site.test/'), $html)->body)->toBe([]);
});

it('ignores fingerprints when the host has its own pattern', function (): void {
    $repo = patternsRepo(
        ['site.test.txt' => 'body: //main', 'fp.test.txt' => 'title: //fp'],
        [],
        ['MARK' => 'fp.test'],
    );

    expect($repo->resolve(Url::fromUserInput('https://site.test/'), 'MARK')->title)->toBe([]);
});

it('returns an empty pattern when nothing matches', function (): void {
    expect(patternsRepo([])->resolve(Url::fromUserInput('https://nothing.test/'))->isEmpty())->toBeTrue();
});

it('copes with missing directories', function (): void {
    $repo = new FilesystemPatternRepository('/nonexistent/standard', '/nonexistent/custom');

    expect($repo->resolve(Url::fromUserInput('https://example.com/'))->isEmpty())->toBeTrue()
        ->and(iterator_to_array($repo->all()))->toBe([]);
});

it('finds a host without fallbacks', function (): void {
    $repo = patternsRepo(['example.com.txt' => 'body: //main']);

    expect($repo->find('WWW.example.com')?->body)->toBe(['//main'])
        ->and($repo->find('news.example.com'))->toBeNull();
});

it('saves validated patterns to the custom directory', function (): void {
    $repo = patternsRepo(['example.com.txt' => 'body: //main']);
    $repo->save('Example.com', 'body: //article');

    expect($repo->sourceOf('example.com'))->toBe('body: //article')
        ->and($repo->find('example.com')?->body)->toBe(['//article', '//main']);
});

it('refuses to save invalid patterns', function (): void {
    expect(fn () => patternsRepo([])->save('example.com', 'title: //div['))->toThrow(PatternParseError::class);
});

it('refuses unsafe host names', function (string $host): void {
    expect(fn () => patternsRepo([])->save($host, 'body: //main'))->toThrow(PatternParseError::class);
})->with(['../etc/passwd', 'a/b', '', 'exa mple.com']);

it('deletes only the custom file', function (): void {
    $repo = patternsRepo(['example.com.txt' => 'body: //main'], ['example.com.txt' => 'body: //custom']);
    $repo->delete('example.com');

    expect($repo->sourceOf('example.com'))->toBe('body: //main');
});

it('reports the source of the winning file', function (): void {
    $repo = patternsRepo(['example.com.txt' => 'body: //main']);

    expect($repo->sourceOf('example.com'))->toBe('body: //main')
        ->and($repo->sourceOf('missing.test'))->toBeNull();
});

it('lists all known hosts once', function (): void {
    $repo = patternsRepo(
        ['example.com.txt' => 'body: //main', 'other.test.txt' => 'body: //x', 'README.md' => 'not a pattern'],
        ['example.com.txt' => 'title: //h1'],
    );

    expect(array_keys(iterator_to_array($repo->all())))->toBe(['example.com', 'other.test']);
});

it('works with the committed fixtures', function (): void {
    $fixtures = __DIR__.'/../../../Fixtures/patterns';
    $repo = patternsRepo([
        'example.com.txt' => (string) file_get_contents($fixtures.'/example.com.txt'),
        '*.example.com.txt' => (string) file_get_contents($fixtures.'/*.example.com.txt'),
        'global.txt' => (string) file_get_contents($fixtures.'/global.txt'),
    ], ['example.com.txt' => (string) file_get_contents($fixtures.'/custom-override.txt')]);

    $pattern = $repo->resolve(Url::fromUserInput('https://news.example.com/story'));

    expect($pattern->body)->toBe(['//article', '//main'])
        ->and($pattern->title)->toBe(['//h1'])
        ->and($pattern->prune)->toBeFalse()
        ->and($pattern->strip)->toBe(['//aside', '//nav'])
        ->and($pattern->stripIdOrClass)->toBe(['share']);
});
