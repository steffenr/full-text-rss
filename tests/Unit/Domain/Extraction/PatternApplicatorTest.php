<?php

declare(strict_types=1);

use App\Domain\Extraction\NativeAdDetector;
use App\Domain\Extraction\PatternApplicator;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;
use App\Infrastructure\Html\HtmlDocument;
use App\Infrastructure\Patterns\PatternFileParser;

function patternFixture(string $name): SitePattern
{
    return new PatternFileParser()->parse((string) file_get_contents(__DIR__.'/../../../Fixtures/patterns/'.$name));
}

function applyPattern(SitePattern $pattern, ?string $html = null): array
{
    $doc = HtmlDocument::fromHtml($html ?? htmlFixture('patterned.html'));

    return [$doc, new PatternApplicator()->apply($doc, $pattern, Url::fromUserInput('https://x.test/a'))];
}

it('extracts title, body, author and date from patterns', function (): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('patterned.html'));
    $pattern = patternFixture('site.txt');
    $result = new PatternApplicator()->apply($doc, $pattern, Url::fromUserInput('https://x.test/a'));

    expect($result->title)->toBe('Pattern Title')
        ->and($result->body)->not->toBeNull()
        ->and($result->author)->toBe('Grace Hopper')
        ->and($result->date?->format('Y-m-d'))->toBe('2026-03-04');
});

it('strips matching nodes, classes and image sources', function (): void {
    [$doc, $result] = applyPattern(patternFixture('site.txt'));
    $body = $doc->serialize($result->body);

    expect($body)->toContain('Pattern body first paragraph')
        ->not->toContain('Subscribe to our newsletter')
        ->not->toContain('Buy now')
        ->not->toContain('tracker.gif');
});

it('resolves the next page link when its condition holds', function (): void {
    [, $result] = applyPattern(patternFixture('site.txt'));

    expect($result->nextPageUrl)->toBe('https://x.test/a?page=2');
});

it('ignores a link whose if_page_contains condition fails', function (): void {
    $pattern = new SitePattern(nextPageLink: ['//a[@class="next"]'], ifPageContains: ['//a[@class="next"]' => '//div[@id="missing"]']);
    [, $result] = applyPattern($pattern);

    expect($result->nextPageUrl)->toBeNull();
});

it('resolves single page links from attribute selections', function (): void {
    $pattern = new SitePattern(singlePageLink: ['//a[@class="next"]/@href']);
    [, $result] = applyPattern($pattern);

    expect($result->singlePageUrl)->toBe('https://x.test/a?page=2');
});

it('uses the first expression that matches', function (): void {
    $pattern = new SitePattern(title: ['//h2[@id="nope"]', '//h1'], body: ['//div[@id="nope"]', '//div[@id="story"]']);
    [, $result] = applyPattern($pattern);

    expect($result->title)->toBe('Pattern Title')
        ->and($result->body?->attributes?->getNamedItem('id')?->nodeValue)->toBe('story');
});

it('wraps several body matches in document order', function (): void {
    $pattern = new SitePattern(body: ['//div[@id="story"]/p']);
    [$doc, $result] = applyPattern($pattern);

    expect($result->body?->nodeName)->toBe('div')
        ->and($result->body?->childNodes->length)->toBe(4)
        ->and($doc->serialize($result->body))->toStartWith('<div><p>Pattern body first');
});

it('splits and joins multiple authors', function (): void {
    $pattern = new SitePattern(author: ['//p[@class="by"]']);
    [, $result] = applyPattern($pattern, '<p class="by">By Ada Lovelace and Grace Hopper; Alan Turing, Ada Lovelace</p>');

    expect($result->author)->toBe('Ada Lovelace, Grace Hopper, Alan Turing');
});

it('ignores invalid xpath and unparseable dates', function (): void {
    $pattern = new SitePattern(title: ['//h1['], date: ['//h1']);
    [, $result] = applyPattern($pattern);

    expect($result->title)->toBeNull()->and($result->date)->toBeNull();
});

it('returns nothing when the pattern is empty', function (): void {
    [, $result] = applyPattern(SitePattern::empty());

    expect($result->title)->toBeNull()
        ->and($result->body)->toBeNull()
        ->and($result->nextPageUrl)->toBeNull();
});

it('detects native ads from clues', function (): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('patterned.html'));

    expect(new NativeAdDetector()->detect($doc, patternFixture('site.txt')))->toBeTrue()
        ->and(new NativeAdDetector()->detect($doc, SitePattern::empty()))->toBeFalse();
});
