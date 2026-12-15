<?php

declare(strict_types=1);

use App\Application\ManagePatterns\LegacyConfigError;
use App\Application\ManagePatterns\LegacyConfigParser;
use App\Application\ManagePatterns\MapLegacyOptions;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Hash;

function legacyFixture(): string
{
    return __DIR__.'/../../Fixtures/legacy/custom_config.php';
}

it('parses plain option assignments without executing the file', function (): void {
    $options = new LegacyConfigParser()->parse((string) file_get_contents(legacyFixture()));

    expect($options['default_entries'])->toBe(7)
        ->and($options['summary'])->toBeFalse()
        ->and($options['links'])->toBe('footnotes')
        ->and($options['message_to_prepend'])->toBe("Via <b>FTR</b>: it's here")
        ->and($options['error_message'])->toBe("[no content]\n")
        ->and($options['blocked_urls'])->toBe(['example.org', 'bad.example.net'])
        ->and($options['api_keys'])->toBe([1 => 'first-key', 2 => 'second-key'])
        ->and($options['allowed_urls'])->toBe([]);
});

it('parses negative numbers, null and nested arrays', function (): void {
    $options = new LegacyConfigParser()->parse('<?php $options->a = -3; $options->b = NULL; $options->c = [["x" => 1.5]]; $options->a = 4;');

    expect($options)->toBe(['a' => 4, 'b' => null, 'c' => [['x' => 1.5]]]);
});

it('rejects anything that is not a literal option assignment', function (string $source): void {
    expect(fn (): array => new LegacyConfigParser()->parse($source))->toThrow(LegacyConfigError::class);
})->with([
    'function call' => '<?php system("id");',
    'include' => '<?php include "x.php";',
    'variable value' => '<?php $options->a = $other;',
    'concatenation' => '<?php $options->a = "x" . "y";',
    'interpolation' => '<?php $options->a = "x {$y}";',
    'other variable' => '<?php $config->a = 1;',
    'constant' => '<?php $options->a = PHP_VERSION;',
    'missing semicolon' => '<?php $options->a = 1',
    'heredoc' => "<?php \$options->a = <<<EOT\nx\nEOT;\n",
    'inline html' => 'hello <?php $options->a = 1;',
]);

it('maps legacy options without executing the file', function (): void {
    $result = new MapLegacyOptions()->map(new LegacyConfigParser()->parse((string) file_get_contents(legacyFixture())));

    expect($result['config']['fulltext']['default_entries'])->toBe(7)
        ->and($result['config']['fulltext']['cache']['ttl'])->toBe(600)
        ->and($result['config']['fulltext']['blocked_urls'])->toBe(['example.org', 'bad.example.net'])
        ->and($result['config']['fulltext'])->not->toHaveKeys(['api_keys', 'key_required'])
        ->and($result['env']['FTR_CACHE_TTL'])->toBe('600')
        ->and($result['env']['FTR_CACHE_ENABLED'])->toBe('true')
        ->and($result['env']['FTR_SUMMARY'])->toBe('false')
        ->and($result['env']['FTR_DEBUG'])->toBe('admin')
        ->and($result['env']['FTR_ADMIN_USERNAME'])->toBe('boss')
        ->and(Hash::check('hunter2', $result['env']['FTR_ADMIN_PASSWORD_HASH']))->toBeTrue()
        ->and($result['env'])->not->toHaveKey('FTR_ADMIN_PASSWORD')
        ->and($result['unmapped'])->toBe(['api_keys', 'key_required']);
});

it('reports unknown options and wrong types as unmapped', function (): void {
    $result = new MapLegacyOptions()->map(['smart_cache' => true, 'max_entries' => 'lots', 'default_entries' => '8']);

    expect($result['unmapped'])->toBe(['max_entries (expected an integer)', 'smart_cache'])
        ->and($result['env']['FTR_DEFAULT_ENTRIES'])->toBe('8');
});

it('prints a report and writes nothing without --write', function (): void {
    $this->artisan('ftr:import-legacy-config', ['path' => legacyFixture()])
        ->expectsOutputToContain('FTR_DEFAULT_ENTRIES=7')
        ->expectsOutputToContain('FTR_ADMIN_PASSWORD_HASH=***')
        ->doesntExpectOutputToContain('first-key')
        ->assertOk();

    $this->assertFileDoesNotExist(base_path('.env.ftr'));
});

it('writes env and config output only with --write', function (): void {
    $out = sys_get_temp_dir().'/ftr-legacy-'.bin2hex(random_bytes(4));
    mkdir($out);
    register_shutdown_function(static fn (): bool => new Filesystem()->deleteDirectory($out));

    $this->artisan('ftr:import-legacy-config', ['path' => legacyFixture(), '--write' => true, '--out' => $out])->assertOk();

    $env = (string) file_get_contents($out.'/.env.ftr');
    $config = require $out.'/fulltext.legacy.php';

    expect($env)->toContain('FTR_DEFAULT_ENTRIES=7')
        ->toContain('FTR_MESSAGE_PREPEND="Via <b>FTR</b>: it\'s here"')
        ->toContain('FTR_ERROR_MESSAGE="[no content]\n"')
        ->toContain("FTR_ADMIN_PASSWORD_HASH='\$2y\$")
        ->and(Dotenv\Dotenv::parse($env))->toMatchArray([
            'FTR_MESSAGE_PREPEND' => "Via <b>FTR</b>: it's here",
            'FTR_ERROR_MESSAGE' => "[no content]\n",
            'FTR_DEBUG' => 'admin',
        ])
        ->and(Hash::check('hunter2', Dotenv\Dotenv::parse($env)['FTR_ADMIN_PASSWORD_HASH']))->toBeTrue()
        ->and($config['default_entries'])->toBe(7)
        ->and($config['cache'])->toBe(['enabled' => true, 'ttl' => 600]);

    $this->artisan('ftr:import-legacy-config', ['path' => legacyFixture(), '--write' => true, '--out' => $out])->assertFailed();
});

it('refuses php code that is not a plain assignment', function (): void {
    file_put_contents($tmp = (string) tempnam(sys_get_temp_dir(), 'cfg'), '<?php system("id");');

    $this->artisan('ftr:import-legacy-config', ['path' => $tmp])->expectsOutputToContain('Line 1')->assertFailed();
});

it('fails for a missing file', function (): void {
    $this->artisan('ftr:import-legacy-config', ['path' => '/nonexistent/custom_config.php'])->assertFailed();
});
