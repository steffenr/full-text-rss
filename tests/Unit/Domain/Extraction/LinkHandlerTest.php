<?php

declare(strict_types=1);

use App\Domain\Extraction\LinkHandler;
use App\Domain\Extraction\LinkMode;
use App\Domain\Extraction\UrlAbsolutizer;
use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;

function handledLinks(LinkMode $mode): HtmlDocument
{
    $doc = HtmlDocument::fromHtml(htmlFixture('links.html'));
    new LinkHandler()->handle($doc, $doc->body(), $mode, Url::fromUserInput('https://x.test/dir/page'));

    return $doc;
}

it('converts links to footnotes and removes them on request', function (): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('links.html'));
    new LinkHandler()->handle($doc, $doc->body(), LinkMode::Footnotes, Url::fromUserInput('https://x.test/'));

    expect($doc->serialize())->toContain('[1]')->toContain('https://example.com/');
});

it('numbers unique urls once in footnote mode', function (): void {
    $html = handledLinks(LinkMode::Footnotes)->serialize();

    expect($html)->toContain('the example [1]')
        ->toContain('a local page [2]')
        ->toContain('the same example [1]')
        ->not->toContain('[3]')
        ->toContain('https://x.test/local/page');
});

it('absolutises links in preserve mode', function (): void {
    $doc = handledLinks(LinkMode::Preserve);

    expect($doc->first('//a[.="a local page"]')?->attributes?->getNamedItem('href')?->nodeValue)->toBe('https://x.test/local/page')
        ->and($doc->first('//a[.="jump"]')?->attributes?->getNamedItem('href')?->nodeValue)->toBe('https://x.test/dir/page#section')
        ->and($doc->first('//a[.="mail us"]')?->attributes?->getNamedItem('href')?->nodeValue)->toBe('mailto:editor@example.com');
});

it('unwraps script links in every mode', function (LinkMode $mode): void {
    $doc = handledLinks($mode);

    expect($doc->xpath('//a[starts-with(@href, "javascript")]'))->toBe([])
        ->and($doc->text('//body'))->toContain('a script link');
})->with([[LinkMode::Preserve], [LinkMode::Footnotes], [LinkMode::Remove]]);

it('removes anchors but keeps their text', function (): void {
    $doc = handledLinks(LinkMode::Remove);

    expect($doc->xpath('//a'))->toBe([])
        ->and($doc->text('//p[1]'))->toBe('Read the example and a local page.');
});

it('returns null for unusable references', function (string $reference, bool $image, ?string $expected): void {
    expect(new UrlAbsolutizer()->absolute(Url::fromUserInput('https://x.test/a/b'), $reference, $image))->toBe($expected);
})->with([
    ['../c', false, 'https://x.test/c'],
    ['javascript:alert(1)', false, null],
    ['mailto:x@y.z', false, null],
    ['data:image/png;base64,AAAA', false, null],
    ['data:image/png;base64,AAAA', true, 'data:image/png;base64,AAAA'],
    ['  ', false, null],
]);
