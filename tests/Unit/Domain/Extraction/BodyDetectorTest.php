<?php

declare(strict_types=1);

use App\Domain\Extraction\BodyDetector;
use App\Domain\Extraction\CandidateScorer;
use App\Infrastructure\Html\HtmlDocument;

function detectIn(string $html): ?DOMNode
{
    return new BodyDetector(new CandidateScorer)->detect(HtmlDocument::fromHtml($html));
}

it('detects the article body and not the nav', function (): void {
    $body = detectIn(htmlFixture('blog.html'));

    expect($body)->not->toBeNull()
        ->and(trim(strip_tags($body->textContent)))->toContain('paragraph')
        ->and($body->textContent)->not->toContain('Archive')
        ->and($body->textContent)->not->toContain('Great post');
});

it('joins sibling parts of a split story', function (): void {
    $body = detectIn(htmlFixture('news.html'));

    expect($body?->textContent)->toContain('arctic tern')
        ->toContain('prevailing winds')
        ->not->toContain('Related: penguins')
        ->not->toContain('Tweet');
});

it('prefers the article element over a sidebar', function (): void {
    $body = detectIn(htmlFixture('article-tag.html'));

    expect($body?->textContent)->toContain('Semantic markup')
        ->not->toContain('Newsletter');
});

it('picks the main content on a navigation heavy page', function (): void {
    $body = detectIn(htmlFixture('nav-heavy.html'));

    expect($body?->textContent)->toContain('riverside park')
        ->not->toContain('Most read')
        ->not->toContain('Privacy');
});

it('falls back to the body element when nothing scores', function (): void {
    expect(detectIn('<span>Just a short note.</span>')?->nodeName)->toBe('body');
});

it('returns null for an empty page', function (): void {
    expect(detectIn('<html><body>  </body></html>'))->toBeNull();
});
