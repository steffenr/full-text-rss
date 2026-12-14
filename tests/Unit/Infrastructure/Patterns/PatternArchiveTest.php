<?php

declare(strict_types=1);

use App\Infrastructure\Patterns\PatternArchive;

function patternZip(int $files): string
{
    $path = tempnam(sys_get_temp_dir(), 'ftr-zip-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    for ($i = 0; $i < $files; $i++) {
        $zip->addFromString(sprintf('site%d.example.txt', $i), "title: //h1\nbody: //article\n");
    }

    $zip->close();

    return $path;
}

it('reads the txt files of an archive', function (): void {
    $path = patternZip(3);

    $result = new PatternArchive()->read($path);

    expect(array_keys($result['files']))->toBe(['site0.example', 'site1.example', 'site2.example'])
        ->and($result['files']['site0.example'])->toBe("title: //h1\nbody: //article\n")
        ->and($result['skipped'])->toBe([]);

    unlink($path);
});

it('keeps memory proportional to the content when reading many small files', function (): void {
    $path = patternZip(1_000);

    $before = memory_get_usage();
    $result = new PatternArchive()->read($path);
    $retained = memory_get_usage() - $before;

    expect($result['files'])->toHaveCount(1_000)
        // 1000 files of ~30 bytes: a few hundred KB at most, never one
        // full per-entry read buffer (256 KB) for each of them.
        ->and($retained)->toBeLessThan(8 * 1024 * 1024);

    unlink($path);
});
