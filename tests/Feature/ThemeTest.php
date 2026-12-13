<?php

declare(strict_types=1);

it('follows the system theme when no theme was chosen', function (): void {
    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->toMatch('/<html\b(?![^>]*data-theme)[^>]*>/');
});

it('renders the chosen theme on the html element', function (string $theme): void {
    $this->withUnencryptedCookie('theme', $theme)
        ->get('/')
        ->assertOk()
        ->assertSee('data-theme="'.$theme.'"', false);
})->with(['light', 'dark']);

it('ignores an unknown theme value', function (): void {
    $html = (string) $this->withUnencryptedCookie('theme', '"><script>')
        ->get('/')
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/<html\b(?![^>]*data-theme)[^>]*>/');
});

it('applies the chosen theme on admin pages', function (): void {
    $this->withUnencryptedCookie('theme', 'dark')
        ->get(route('admin.login'))
        ->assertOk()
        ->assertSee('data-theme="dark"', false)
        ->assertSee('x-data="theme"', false);
});

it('has a theme toggle and a buy me a coffee link in the header', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('x-data="theme"', false)
        ->assertSee('href="https://buymeacoffee.com/steffenr" target="_blank" rel="noopener noreferrer"', false);
});
