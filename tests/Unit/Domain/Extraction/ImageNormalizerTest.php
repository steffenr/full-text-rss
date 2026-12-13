<?php

declare(strict_types=1);

use App\Domain\Extraction\ImageNormalizer;
use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;

function normalisedImages(bool $keep = true): HtmlDocument
{
    $doc = HtmlDocument::fromHtml(htmlFixture('lazy-images.html'));
    new ImageNormalizer()->normalise($doc, $doc->body(), Url::fromUserInput('https://x.test/a/b'), $keep);

    return $doc;
}

function attr(?DOMNode $node, string $name): ?string
{
    return $node instanceof DOMElement && $node->hasAttribute($name) ? $node->getAttribute($name) : null;
}

it('absolutises lazy images and drops srcset when relative-only', function (): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('lazy-images.html'));
    new ImageNormalizer()->normalise($doc, $doc->body(), Url::fromUserInput('https://x.test/a/b'), true);

    expect($doc->first('//img')->getAttribute('src'))->toBe('https://x.test/img/a.jpg')
        ->and($doc->first('//img[2]')->hasAttribute('srcset'))->toBeFalse();
});

it('drops sizes together with an unusable srcset', function (): void {
    expect(attr(normalisedImages()->first('//img[@alt="Second"]'), 'sizes'))->toBeNull()
        ->and(attr(normalisedImages()->first('//img[@alt="Second"]'), 'src'))->toBe('https://x.test/img/b.jpg');
});

it('absolutises every srcset candidate', function (): void {
    $third = normalisedImages()->first('//img[@alt="Third"]');

    expect(attr($third, 'src'))->toBe('https://x.test/a/img/c.jpg')
        ->and(attr($third, 'srcset'))->toBe('https://x.test/a/img/c-small.jpg 480w, https://x.test/img/c-large.jpg 1024w');
});

it('resolves protocol-relative lazy sources', function (): void {
    expect(attr(normalisedImages()->first('//img[@alt="Fourth"]'), 'src'))->toBe('https://cdn.example.net/d.jpg');
});

it('removes images with unusable sources', function (): void {
    expect(normalisedImages()->first('//img[@alt="Fifth"]'))->toBeNull();
});

it('keeps only presentational attributes', function (): void {
    $first = normalisedImages()->first('//img[@alt="First"]');

    expect(attr($first, 'width'))->toBe('640')
        ->and(attr($first, 'height'))->toBe('480')
        ->and(attr($first, 'onload'))->toBeNull()
        ->and(attr($first, 'data-src'))->toBeNull()
        ->and(attr($first, 'class'))->toBeNull();
});

it('absolutises picture sources', function (): void {
    expect(attr(normalisedImages()->first('//picture/source'), 'srcset'))->toBe('https://x.test/img/e.webp');
});

it('removes all images when images are disabled', function (): void {
    $doc = normalisedImages(false);

    expect($doc->xpath('//img'))->toBe([])
        ->and($doc->xpath('//picture'))->toBe([]);
});
