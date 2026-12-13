<?php

declare(strict_types=1);

it('accepts GET and POST on the legacy feed path', function (): void {
    $this->get('/makefulltextfeed.php')->assertStatus(400)->assertSee('No URL supplied');
    $this->post('/makefulltextfeed.php', [])->assertStatus(400)->assertSee('No URL supplied');
});

it('routes aliases to the same endpoint', function (): void {
    expect(route('feed.legacy'))->toContain('/makefulltextfeed.php')
        ->and(route('feed.modern'))->toContain('/feed')
        ->and(route('extract.legacy'))->toContain('/extract.php')
        ->and(route('extract.modern'))->toContain('/extract');
});

it('answers the extract paths without a url', function (): void {
    $this->get('/extract.php')->assertStatus(400)->assertSee('No URL supplied');
    $this->get('/extract')->assertStatus(400)->assertSee('No URL supplied');
});
