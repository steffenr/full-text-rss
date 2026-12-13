<?php

declare(strict_types=1);

use App\Domain\Extraction\ParserName;
use App\Domain\SitePattern\SitePattern;

it('starts empty', function (): void {
    $pattern = SitePattern::empty();

    expect($pattern->title)->toBe([])
        ->and($pattern->body)->toBe([])
        ->and($pattern->httpHeader)->toBe([])
        ->and($pattern->prune)->toBeNull()
        ->and($pattern->parser)->toBeNull()
        ->and($pattern->isEmpty())->toBeTrue();
});

it('merges lists with the receiver first and without duplicates', function (): void {
    $merged = new SitePattern(title: ['//h2', '//h1'], strip: ['//a'])
        ->merge(new SitePattern(title: ['//h1', '//h3'], strip: ['//b']));

    expect($merged->title)->toBe(['//h2', '//h1', '//h3'])
        ->and($merged->strip)->toBe(['//a', '//b']);
});

it('keeps the first non-null scalar', function (): void {
    $merged = new SitePattern(prune: false)
        ->merge(new SitePattern(prune: true, tidy: true, parser: ParserName::Libxml));

    expect($merged->prune)->toBeFalse()
        ->and($merged->tidy)->toBeTrue()
        ->and($merged->parser)->toBe(ParserName::Libxml);
});

it('lets the receiver win per header and per link condition', function (): void {
    $merged = new SitePattern(httpHeader: ['User-Agent' => 'mine'], ifPageContains: ['//a[@rel="next"]' => '//div[@id="x"]'])
        ->merge(new SitePattern(
            httpHeader: ['User-Agent' => 'theirs', 'Cookie' => 'c=1'],
            ifPageContains: ['//a[@rel="next"]' => '//other', '//a[@class="single"]' => '//y'],
        ));

    expect($merged->httpHeader)->toBe(['User-Agent' => 'mine', 'Cookie' => 'c=1'])
        ->and($merged->ifPageContains)->toBe(['//a[@rel="next"]' => '//div[@id="x"]', '//a[@class="single"]' => '//y']);
});

it('appends find and replace pairs without breaking their pairing', function (): void {
    $merged = new SitePattern(findString: ['a', 'b'], replaceString: ['1', '2'])
        ->merge(new SitePattern(findString: ['a', 'c'], replaceString: ['1', '3']));

    expect($merged->findString)->toBe(['a', 'b', 'c'])
        ->and($merged->replaceString)->toBe(['1', '2', '3']);
});

it('knows when autodetection is allowed', function (): void {
    expect(SitePattern::empty()->allowsAutodetect())->toBeTrue()
        ->and(new SitePattern(autodetectOnFailure: false)->allowsAutodetect())->toBeFalse();
});
