<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Runs scripts/next-version.sh in a fresh git repository that carries the
 * given tags, the way release.yml runs it on a checkout with tags fetched.
 *
 * @param  list<string>  $tags
 */
function nextVersion(string $bump, array $tags = []): object
{
    $directory = sys_get_temp_dir().'/ftr-next-version-'.bin2hex(random_bytes(4));
    File::makeDirectory($directory);

    $git = fn (string $command) => Process::path($directory)->env([
        'GIT_AUTHOR_NAME' => 'test', 'GIT_AUTHOR_EMAIL' => 'test@example.test',
        'GIT_COMMITTER_NAME' => 'test', 'GIT_COMMITTER_EMAIL' => 'test@example.test',
    ])->run($command)->throw();

    $git('git init --quiet');
    $git('git commit --quiet --allow-empty -m init');

    foreach ($tags as $tag) {
        $git('git tag '.escapeshellarg($tag));
    }

    $result = Process::path($directory)->run(['bash', base_path('scripts/next-version.sh'), $bump]);
    File::deleteDirectory($directory);

    return $result;
}

it('starts at 0.1.0 when nothing is tagged yet', function (): void {
    $result = nextVersion('minor');

    expect($result->successful())->toBeTrue()
        ->and($result->output())->toContain("next=0.1.0\n")
        ->and($result->output())->toContain("tag=v0.1.0\n");
});

it('bumps from the highest release tag', function (string $bump, string $expected): void {
    $result = nextVersion($bump, ['v0.9.0', 'v1.2.3', 'v1.10.0']);

    expect($result->output())->toContain('next='.$expected."\n");
})->with([
    'patch' => ['patch', '1.10.1'],
    'minor' => ['minor', '1.11.0'],
    'major' => ['major', '2.0.0'],
]);

it('accepts tags without the v prefix and ignores prereleases', function (): void {
    $result = nextVersion('patch', ['2.0.0', 'v3.0.0-rc1', 'latest']);

    expect($result->output())->toContain("next=2.0.1\n");
});

it('rejects an unknown bump', function (): void {
    $result = nextVersion('huge');

    expect($result->exitCode())->toBe(2)
        ->and($result->errorOutput())->toContain('usage');
});
