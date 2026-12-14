<?php

declare(strict_types=1);

it('links the footer version to its release', function (): void {
    config(['app.version' => '0.1.1']);

    $this->get('/')
        ->assertSee('<footer', false)
        ->assertSee('href="https://github.com/steffenr/full-text-rss/releases/tag/v0.1.1"', false)
        ->assertSee('v0.1.1');
});

it('shows development builds without a release link', function (): void {
    config(['app.version' => 'dev']);

    $this->get('/')
        ->assertSee('<footer', false)
        ->assertDontSee('/releases/tag/')
        ->assertSee('dev');
});

it('shows the version on admin pages too', function (): void {
    config(['app.version' => '0.1.1']);

    $this->get(route('admin.login'))->assertSee('v0.1.1');
});
