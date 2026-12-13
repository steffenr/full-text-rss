<?php

declare(strict_types=1);

it('renders the help page', function (): void {
    $this->get('/help')->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('id="presets"', false)
        ->assertSee(route('feed.modern', absolute: false))
        ->assertSee(route('extract.modern', absolute: false))
        ->assertSee('makefulltextfeed.php');
});

it('links to help from the header', function (): void {
    $this->get('/')->assertSee('href="'.route('help').'"', false);
});

it('marks help as the current page', function (): void {
    $html = (string) $this->get('/help')->getContent();

    expect($html)->toMatch('/href="'.preg_quote(route('help'), '/').'" class="nav-link"\s+aria-current="page"/');

    $this->get('/')->assertDontSee('class="nav-link" aria-current="page">Help', false);
});
