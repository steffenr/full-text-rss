<?php

declare(strict_types=1);

use App\Domain\Extraction\ContentCleaner;
use App\Infrastructure\Html\HtmlDocument;

function cleaned(string $html): HtmlDocument
{
    $doc = HtmlDocument::fromHtml($html);
    new ContentCleaner()->clean($doc, $doc->body());

    return $doc;
}

it('removes boilerplate and keeps paragraphs', function (): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('boilerplate.html'));
    new ContentCleaner()->clean($doc, $doc->body());

    expect($doc->text('//div[@id="comment"]'))->toBeNull()
        ->and($doc->text('//nav'))->toBeNull()
        ->and($doc->text('//p[1]'))->toContain('Real article');
});

it('removes scripts, forms, embeds and other non-content elements', function (): void {
    $html = cleaned(htmlFixture('boilerplate.html'))->serialize();

    expect($html)->not->toContain('trackPageView')
        ->not->toContain('Enable JavaScript')
        ->not->toContain('<form')
        ->not->toContain('<iframe')
        ->not->toContain('Subscribe')
        ->not->toContain('Copyright notice')
        ->not->toContain('Related stories')
        ->not->toContain('Share this');
});

it('removes hidden elements and dense link blocks', function (): void {
    $html = cleaned(htmlFixture('boilerplate.html'))->serialize();

    expect($html)->not->toContain('Hidden teaser')
        ->not->toContain('Screen-reader hidden')
        ->not->toContain('>Three<');
});

it('drops style and event attributes', function (): void {
    $html = cleaned(htmlFixture('boilerplate.html'))->serialize();

    expect($html)->not->toContain('style=')
        ->not->toContain('onclick')
        ->toContain('Real article text');
});

it('removes empty nodes but keeps figures and images', function (): void {
    $doc = cleaned(htmlFixture('boilerplate.html'));

    expect($doc->xpath('//p[not(normalize-space())]'))->toBe([])
        ->and($doc->xpath('//span'))->toBe([])
        ->and($doc->first('//figure/img')?->attributes?->getNamedItem('alt')?->nodeValue)->toBe('kept')
        ->and($doc->text('//figcaption'))->toBe('Kept caption');
});

it('unwraps redundant wrappers', function (): void {
    $doc = cleaned(htmlFixture('boilerplate.html'));

    expect($doc->text('//div[@class="story"]/p[2]'))->toBe('Wrapped paragraph that should survive the unwrapping.');
});

it('collapses whitespace outside pre', function (): void {
    $doc = cleaned(htmlFixture('boilerplate.html'));

    expect($doc->html('//p[contains(., "Second")]'))->toBe(' Second paragraph with messy whitespace. ')
        ->and($doc->first('//pre')?->textContent)->toBe("  keep   this\n     spacing  ");
});

it('keeps the root node even if its class looks negative', function (): void {
    $doc = HtmlDocument::fromHtml('<div class="sidebar-layout"><p>Content inside.</p></div>');
    $root = $doc->first('//div');
    new ContentCleaner()->clean($doc, $root);

    expect($doc->text('//div'))->toBe('Content inside.');
});

it('keeps blocks whose class is net positive', function (): void {
    $doc = cleaned('<div class="entry-footer"><p>Author bio paragraph with real words in it.</p></div>');

    expect($doc->text('//body'))->toContain('Author bio');
});

it('skips heuristic pruning when asked', function (): void {
    $doc = HtmlDocument::fromHtml('<div class="story"><p>Keep me.</p><div class="related"><p>Related but wanted.</p></div><script>x()</script></div>');
    new ContentCleaner()->clean($doc, $doc->first('//div[@class="story"]'), prune: false);

    expect($doc->text('//body'))->toContain('Related but wanted.')
        ->and($doc->xpath('//script'))->toBe([]);
});
