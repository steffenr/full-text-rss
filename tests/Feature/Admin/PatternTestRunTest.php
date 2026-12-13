<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    isolateNetwork();
    $custom = sys_get_temp_dir().'/ftr-test-run-'.bin2hex(random_bytes(4));
    mkdir($custom);
    copy(__DIR__.'/../../Fixtures/patterns/site.txt', $custom.'/example.com.txt');
    config(['site-patterns.custom_path' => $custom]);
    Http::fake(['example.com/*' => Http::response(htmlFixture('patterned.html'))]);
});

it('runs the real pipeline for a test url', function (): void {
    $this->actingAsAdmin()->post('/admin/patterns/example.com/test', ['url' => 'https://example.com/a'])
        ->assertOk()
        ->assertSee('Pattern Title')
        ->assertSee('Grace Hopper')
        ->assertSee('Extracted');
});

it('reports directives used, stripped nodes and the host chain', function (): void {
    $this->actingAsAdmin()->post('/admin/patterns/example.com/test', ['url' => 'https://example.com/a'])
        ->assertSee('strip_id_or_class')
        ->assertSee('next_page_link')
        ->assertSee('Stripped')
        ->assertSee('example.com');
});

it('tests unsaved content without saving it', function (): void {
    $this->actingAsAdmin()->post('/admin/patterns/example.com/test', ['url' => 'https://example.com/a', 'content' => "title: //div[@class='pager']\nbody: //div[@id='fallback-article']"])
        ->assertOk()
        ->assertSee('Next page')
        ->assertSee('Fallback article text');

    expect(file_get_contents(config('site-patterns.custom_path').'/example.com.txt'))->toContain('headline');
});

it('shows a failure for an unreachable url', function (): void {
    Http::fake(['down.test/*' => Http::response('', 500)]);

    $this->actingAsAdmin()->post('/admin/patterns/example.com/test', ['url' => 'https://down.test/a'])
        ->assertOk()
        ->assertSee('Failed');
});

it('validates the test url', function (): void {
    $this->actingAsAdmin()->post('/admin/patterns/example.com/test', ['url' => 'not a url'])->assertSessionHasErrors('url');
});

it('shows the test form', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns/example.com/test')->assertOk()->assertSee('name="url"', false);
});
