<?php

declare(strict_types=1);

use App\Domain\Extraction\ParserName;
use App\Infrastructure\Patterns\PatternFileParser;
use App\Infrastructure\Patterns\PatternValidator;

it('parses repeated keys, comments and headers', function (): void {
    $pattern = new PatternFileParser()->parse("# c\nstrip: //a\nstrip: //b\nhttp_header: X-Test: 1\ntitle: //h1");

    expect($pattern->strip)->toBe(['//a', '//b'])
        ->and($pattern->httpHeader)->toBe(['X-Test' => '1'])
        ->and($pattern->title)->toBe(['//h1']);
});

it('parses booleans and the parser directive', function (): void {
    $pattern = new PatternFileParser()->parse("prune: no\ntidy: yes\nautodetect_on_failure: false\ninsert_detected_image: 1\nparser: libxml");

    expect($pattern->prune)->toBeFalse()
        ->and($pattern->tidy)->toBeTrue()
        ->and($pattern->autodetectOnFailure)->toBeFalse()
        ->and($pattern->insertDetectedImage)->toBeTrue()
        ->and($pattern->parser)->toBe(ParserName::Libxml);
});

it('ignores invalid boolean and parser values', function (): void {
    $pattern = new PatternFileParser()->parse("prune: maybe\nparser: nope");

    expect($pattern->prune)->toBeNull()->and($pattern->parser)->toBeNull();
});

it('keys if_page_contains by the preceding link directive', function (): void {
    $pattern = new PatternFileParser()->parse(implode("\n", [
        'single_page_link: //a[@class="print"]',
        'if_page_contains: //div[@class="paged"]',
        'next_page_link: //a[@rel="next"]',
        'if_page_contains: //nav[@class="pager"]',
        'single_page_link_in_feed: //a[@class="full"]',
    ]));

    expect($pattern->singlePageLink)->toBe(['//a[@class="print"]'])
        ->and($pattern->nextPageLink)->toBe(['//a[@rel="next"]'])
        ->and($pattern->singlePageLinkInFeed)->toBe(['//a[@class="full"]'])
        ->and($pattern->ifPageContains)->toBe([
            '//a[@class="print"]' => '//div[@class="paged"]',
            '//a[@rel="next"]' => '//nav[@class="pager"]',
        ]);
});

it('pairs find and replace strings in both syntaxes', function (): void {
    $pattern = new PatternFileParser()->parse(implode("\n", [
        'find_string: <p class="x">',
        'replace_string: <p>',
        'replace_string(<br /><br />): </p><p>',
        'http_header(user-agent): Bot/1.0',
    ]));

    expect($pattern->findString)->toBe(['<p class="x">', '<br /><br />'])
        ->and($pattern->replaceString)->toBe(['<p>', '</p><p>'])
        ->and($pattern->httpHeader)->toBe(['user-agent' => 'Bot/1.0']);
});

it('drops an unpaired find_string', function (): void {
    $pattern = new PatternFileParser()->parse("find_string: a\nfind_string: b\nreplace_string: B");

    expect($pattern->findString)->toBe(['b'])->and($pattern->replaceString)->toBe(['B']);
});

it('tolerates unknown directives, junk lines and crlf', function (): void {
    $pattern = new PatternFileParser()->parse("nope: x\r\njunk line\r\n\r\nbody: //main\r\ntest_url: https://example.com/a\r\ntest_contains: Hello");

    expect($pattern->body)->toBe(['//main'])
        ->and($pattern->testUrl)->toBe(['https://example.com/a'])
        ->and($pattern->testContains)->toBe(['Hello']);
});

it('reads the remaining list directives', function (): void {
    $pattern = new PatternFileParser()->parse("author: //span[@class='by']\ndate: //time/@datetime\nstrip_id_or_class: share\nstrip_image_src: tracker.gif\nnative_ad_clue: //div[@class='sponsored']");

    expect($pattern->author)->toBe(["//span[@class='by']"])
        ->and($pattern->date)->toBe(['//time/@datetime'])
        ->and($pattern->stripIdOrClass)->toBe(['share'])
        ->and($pattern->stripImageSrc)->toBe(['tracker.gif'])
        ->and($pattern->nativeAdClue)->toBe(["//div[@class='sponsored']"]);
});

it('reports invalid xpath and unknown directives', function (): void {
    expect(new PatternValidator()->validate("title: //div[\nnope: x"))->toHaveCount(2);
});

it('accepts a valid pattern file', function (): void {
    $content = (string) file_get_contents(__DIR__.'/../../../Fixtures/patterns/example.com.txt');

    expect(new PatternValidator()->validate($content))->toBe([]);
});

it('reports bad booleans, missing colons and invalid encoding with line numbers', function (): void {
    $errors = new PatternValidator()->validate("prune: maybe\njust text\nbody: //main");

    expect($errors)->toHaveCount(2)
        ->and($errors[0])->toContain('Line 1')
        ->and($errors[1])->toContain('Line 2')
        ->and(new PatternValidator()->validate("body: //p\n\xFF\xFE"))->toHaveCount(1);
});
