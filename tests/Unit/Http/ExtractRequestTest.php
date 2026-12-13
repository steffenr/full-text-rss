<?php

declare(strict_types=1);

use App\Domain\Feed\FeedFormat;
use App\Domain\Url\AcceptMode;
use App\Http\Requests\ExtractRequest;

it('forces simple mode regardless of the supplied parameters', function (): void {
    $request = ExtractRequest::fromArray([
        'url' => 'example.com',
        'format' => 'xml',
        'accept' => 'feed',
        'html' => '0',
        'summary' => '0',
        'lang' => '0',
    ]);

    expect($request->feed->format)->toBe(FeedFormat::Json)
        ->and($request->feed->accept)->toBe(AcceptMode::Html)
        ->and($request->feed->summary)->toBeTrue()
        ->and($request->feed->language)->toBe(2)
        ->and($request->feed->url)->toBe('example.com');
});

it('carries raw input html for posting without a fetch', function (): void {
    $request = ExtractRequest::fromArray([
        'url' => 'https://example.com/a',
        'inputhtml' => '<html><body><p>hi</p></body></html>',
    ]);

    expect($request->feed->inputHtml)->toBe('<html><body><p>hi</p></body></html>');
});

it('does not invent a url when only input html is posted', function (): void {
    expect(ExtractRequest::fromArray(['inputhtml' => '<p>x</p>'])->feed->url)->toBe('');
});
