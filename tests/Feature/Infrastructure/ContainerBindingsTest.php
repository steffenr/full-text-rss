<?php

declare(strict_types=1);

use App\Domain\Feed\FeedReader;
use App\Domain\SitePattern\PatternRepository;
use App\Infrastructure\Feed\LaminasFeedReader;
use App\Infrastructure\Patterns\FilesystemPatternRepository;

it('binds the feed reader', function (): void {
    expect(app(FeedReader::class))->toBeInstanceOf(LaminasFeedReader::class);
});

it('binds the pattern repository to the configured directories', function (): void {
    $root = sys_get_temp_dir().'/ftr-binding-'.bin2hex(random_bytes(4));
    mkdir($root.'/custom', 0775, true);
    file_put_contents($root.'/custom/example.com.txt', 'body: //main');
    config(['site-patterns.custom_path' => $root.'/custom', 'site-patterns.standard_path' => $root.'/standard']);

    $repository = app(PatternRepository::class);

    expect($repository)->toBeInstanceOf(FilesystemPatternRepository::class)
        ->and($repository->find('example.com')?->body)->toBe(['//main']);

    unlink($root.'/custom/example.com.txt');
    rmdir($root.'/custom');
    rmdir($root);
});
