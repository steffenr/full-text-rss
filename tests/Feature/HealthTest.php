<?php

declare(strict_types=1);

it('exposes health as json', function (): void {
    $this->get('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertExactJsonStructure(['status', 'version']);
});

it('does not expose the laravel default health route', function (): void {
    $this->get('/up')->assertNotFound();
});

it('reports the version the image was built with', function (): void {
    config()->set('app.version', '1.2.3');

    $this->get('/health')->assertOk()->assertJsonPath('version', '1.2.3');
});

it('reports dev when no version was built in', function (): void {
    expect(config('app.version'))->toBe('dev');
});
