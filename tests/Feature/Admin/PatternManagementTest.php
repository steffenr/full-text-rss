<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;

beforeEach(function (): void {
    $root = sys_get_temp_dir().'/ftr-admin-patterns-'.bin2hex(random_bytes(4));
    mkdir($root.'/custom', 0775, true);
    mkdir($root.'/standard', 0775, true);
    file_put_contents($root.'/standard/example.com.txt', "title: //h1\nbody: //article\n");
    file_put_contents($root.'/standard/news.example.org.txt', "body: //main\n");
    file_put_contents($root.'/custom/news.example.org.txt', "author: //span[@class='by']\n");
    config(['site-patterns.standard_path' => $root.'/standard', 'site-patterns.custom_path' => $root.'/custom']);
    register_shutdown_function(static fn (): bool => new Filesystem()->deleteDirectory($root));
    $this->root = $root;
});

it('requires an admin session', function (): void {
    $this->get('/admin/patterns')->assertRedirect(route('admin.login'));
    $this->put('/admin/patterns/example.com', ['content' => 'body: //x'])->assertRedirect(route('admin.login'));
});

it('lists patterns with source and directive count', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns')
        ->assertOk()
        ->assertSee('example.com')
        ->assertSee('news.example.org')
        ->assertSee('standard')
        ->assertSee('custom')
        ->assertSee('2 directives');
});

it('filters the list by host', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns?q=news')->assertSee('news.example.org')->assertDontSee('>example.com<', false);
});

it('opens a pattern with its source and parsed summary', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns/example.com/edit')
        ->assertOk()
        ->assertSee('title: //h1')
        ->assertSee('name="content"', false)
        ->assertSee('body');
});

it('opens an editor for a new host', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns/new.example.net/edit')->assertOk()->assertSee('new.example.net');
});

it('lists patterns and saves the legacy text format', function (): void {
    $this->actingAsAdmin()->put('/admin/patterns/example.com', ['content' => "title: //h1\nbody: //main"])
        ->assertRedirect(route('admin.patterns.edit', 'example.com'))
        ->assertSessionHas('status');

    expect(file_get_contents($this->root.'/custom/example.com.txt'))->toContain('body: //main')
        ->and(file_get_contents($this->root.'/standard/example.com.txt'))->toContain('body: //article');
});

it('rejects invalid xpath with field errors', function (): void {
    $this->actingAsAdmin()->put('/admin/patterns/example.com', ['content' => 'title: //div['])
        ->assertSessionHasErrors('content');

    expect(file_exists($this->root.'/custom/example.com.txt'))->toBeFalse();
});

it('rejects unknown directives and unsafe hosts', function (): void {
    $this->actingAsAdmin()->put('/admin/patterns/example.com', ['content' => 'frobnicate: yes'])->assertSessionHasErrors('content');
    $this->actingAsAdmin()->put('/admin/patterns/..%2Fetc', ['content' => 'body: //x'])->assertNotFound();
});

it('deletes only the custom file', function (): void {
    $this->actingAsAdmin()->delete('/admin/patterns/news.example.org')->assertRedirect(route('admin.patterns.index'));

    expect(file_exists($this->root.'/custom/news.example.org.txt'))->toBeFalse()
        ->and(file_exists($this->root.'/standard/news.example.org.txt'))->toBeTrue();
});

it('starts a new pattern from the index form', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns/new?host=Fresh.Example.com')->assertRedirect(route('admin.patterns.edit', 'fresh.example.com'));
});
