<?php

declare(strict_types=1);

use App\Infrastructure\Html\HtmlDocument;
use App\Infrastructure\Html\XPathEngine;

it('parses malformed html5 and serializes a subtree', function (): void {
    $doc = HtmlDocument::fromHtml('<div><p>one<p>two<div>three');

    expect($doc->text('//p[1]'))->toBe('one')
        ->and($doc->serialize($doc->first('//div')))->toContain('<p>two</p>');
});

it('decodes entities once and keeps utf-8', function (): void {
    $doc = HtmlDocument::fromHtml('<p>Fish &amp; Chips &mdash; &euro;5</p>');

    expect($doc->text('//p'))->toBe('Fish & Chips — €5');
});

it('flags invalid xpath', function (): void {
    expect(new XPathEngine()->compile('//div['))->toBeFalse()
        ->and(new XPathEngine()->compile('//div[@id="x"]'))->toBeTrue();
});

it('returns nothing for invalid xpath instead of warning', function (): void {
    $doc = HtmlDocument::fromHtml('<p>x</p>');

    expect($doc->xpath('//p['))->toBe([])
        ->and($doc->first('//p['))->toBeNull()
        ->and($doc->text('//p['))->toBeNull();
});

it('reads an article with either parser', function (string $parser): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('article.html'), $parser);

    expect($doc->text('//title'))->toBe('A Sample Article | Example')
        ->and($doc->text('//article/h1'))->toBe('A Sample Article')
        ->and($doc->xpath('//article/p'))->toHaveCount(3)
        ->and($doc->text('//article/p[3]'))->toBe('Second paragraph — with “typographic” quotes.')
        ->and($doc->body()?->nodeName)->toBe('body');
})->with(['html5php', 'libxml']);

it('treats input as utf-8 even when the meta says otherwise', function (string $parser): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('entities.html'), $parser);

    expect($doc->text('//p[@id="raw"]'))->toBe('Grüße aus Köln — 日本')
        ->and($doc->text('//p[@id="named"]'))->toBe('Fish & Chips — €5 © 2026')
        ->and($doc->text('//p[@id="numeric"]'))->toBe('“Quoted” — done')
        ->and($doc->text('//title'))->toBe('Entities & more');
})->with(['html5php', 'libxml']);

it('survives malformed markup with either parser', function (string $parser): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('malformed.html'), $parser);

    expect($doc->text('//title'))->toBe('Broken page')
        ->and($doc->text('//td[2]'))->toBe('cell two')
        ->and($doc->text('//div[@id="content"]'))->toContain('Unclosed paragraph');
})->with(['html5php', 'libxml']);

it('falls back to the html5 parser for unknown names', function (): void {
    expect(HtmlDocument::fromHtml('<p>ok</p>', 'nope')->text('//p'))->toBe('ok');
});

it('handles empty input', function (): void {
    $doc = HtmlDocument::fromHtml('');

    expect($doc->body())->not->toBeNull()
        ->and($doc->xpath('//p'))->toBe([]);
});

it('returns inner html of the first match', function (): void {
    $doc = HtmlDocument::fromHtml('<div id="a"><p>one</p><p>two</p></div>');

    expect($doc->html('//div[@id="a"]'))->toBe('<p>one</p><p>two</p>')
        ->and($doc->html('//nope'))->toBeNull();
});

it('collapses whitespace in text', function (): void {
    $doc = HtmlDocument::fromHtml("<p>  a \n\t b&nbsp; </p>");

    expect($doc->text('//p'))->toBe('a b');
});

it('removes nodes', function (): void {
    $doc = HtmlDocument::fromHtml('<div><p class="ad">ad</p><p>keep</p></div>');
    $doc->remove($doc->first('//p[@class="ad"]'));

    expect($doc->xpath('//p'))->toHaveCount(1)
        ->and($doc->text('//div'))->toBe('keep');
});

it('replaces a node with parsed html', function (): void {
    $doc = HtmlDocument::fromHtml('<div><span id="x">old</span><p>tail</p></div>');
    $doc->replaceWith($doc->first('//span'), '<em>new</em> text <b>bold</b>');

    expect($doc->html('//div'))->toBe('<em>new</em> text <b>bold</b><p>tail</p>');
});

it('serializes the whole document by default', function (): void {
    $html = HtmlDocument::fromHtml('<p>hello</p>')->serialize();

    expect($html)->toContain('<body><p>hello</p></body>');
});

it('serializes subtrees with the libxml serializer', function (): void {
    $doc = HtmlDocument::fromHtml('<div><p>a &amp; b</p></div>', 'libxml');

    expect($doc->serialize($doc->first('//div'), false))->toBe('<div><p>a &amp; b</p></div>');
});

it('exposes the underlying document', function (): void {
    expect(HtmlDocument::fromHtml('<p>x</p>')->document())->toBeInstanceOf(DOMDocument::class);
});

it('always provides a body element', function (string $html): void {
    $doc = HtmlDocument::fromHtml($html);

    expect($doc->body())->not->toBeNull()
        ->and($doc->text('//body'))->toContain('text');
})->with([
    'fragment' => ['<p>text</p>'],
    'bare text' => ['text only'],
    'head only' => ['<title>t</title><p>text</p>'],
    'full' => ['<html><head></head><body><p>text</p></body></html>'],
]);

// GHSA-qx53-78cf-2vg2: markup after such a close tag used to stay inside the raw-text node, was
// serialised unescaped and so reached the sanitizer as something other than what was parsed.
it('ends raw-text elements at every close tag a browser accepts', function (string $element, string $ending): void {
    $document = HtmlDocument::fromHtml("<div><{$element}>raw</{$element}{$ending}<p>after</p></div>");

    expect($document->text("//{$element}"))->toBe('raw')
        ->and($document->text('//div/p'))->toBe('after');
})->with(['script', 'style', 'xmp', 'iframe', 'noembed', 'noframes'])->with([
    'trailing space' => ' >',
    'trailing slash' => '/>',
]);

it('bounds the nesting depth of hostile markup and keeps its text', function (): void {
    $document = HtmlDocument::fromHtml(str_repeat('<div>', 2000).'<p>deep</p>'.str_repeat('</div>', 2000));

    $depth = 0;

    for ($node = $document->first('//p'); $node instanceof DOMElement; $node = $node->parentNode) {
        $depth++;
    }

    expect($document->text('//p'))->toBe('deep')
        ->and($depth)->toBeGreaterThan(1)
        ->toBeLessThanOrEqual(512);
});
