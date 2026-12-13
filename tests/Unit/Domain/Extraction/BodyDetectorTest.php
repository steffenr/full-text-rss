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

/**
 * A long document split into nested sections, each owning its own prose.
 */
function sectionedDocument(string $extra = ''): string
{
    $prose = static fn (string $topic): string => '<p>'.$topic.' explains the rule in detail, with examples, caveats, and the reasons behind it, so that readers understand it fully.</p>'
        .'<p>A second paragraph about '.$topic.' adds more guidance, more commas, and more words to keep it substantial.</p>';
    $section = static fn (string $id, string $inner): string => '<section id="'.$id.'"><h2>'.$id.'</h2>'.$inner.'</section>';

    return '<html><body><nav><a href="/">Home</a> <a href="/a">A</a> <a href="/b">B</a></nav><main><div id="doc-content">'
        .$section('introduction', $prose('Introduction'))
        .$section('layout', $prose('Layout').$section('indentation', $prose('Indentation')).$section('line-length', $prose('Line length').$prose('Wrapping long lines')))
        .$section('naming', $prose('Naming').$section('styles', $prose('Naming styles')).$section('conventions', $prose('Naming conventions')))
        .$section('comments-guide', $prose('Writing comments'))
        .'</div>'.$extra.'</main><footer><a href="/legal">Legal</a></footer></body></html>';
}

it('takes the whole document when the text is split across nested sections', function (): void {
    $text = (string) detectIn(sectionedDocument())?->textContent;

    expect($text)->toContain('Introduction explains')
        ->toContain('Line length explains')
        ->toContain('Naming conventions explains')
        ->toContain('Writing comments explains')
        ->not->toContain('Legal')
        ->not->toContain('Home');
});

it('does not climb into comment threads next to the article', function (): void {
    $comments = '<div class="comments"><div class="comment"><p>'.str_repeat('Great post, thanks, really helpful. ', 3).'</p><p>'.str_repeat('Another short reply here. ', 3).'</p></div>'
        .'<div class="comment"><p>'.str_repeat('I disagree with this point. ', 3).'</p><p>'.str_repeat('More replies follow below. ', 3).'</p></div></div>';

    $text = (string) detectIn(sectionedDocument($comments))?->textContent;

    expect($text)->toContain('Writing comments explains')
        ->not->toContain('Great post')
        ->not->toContain('I disagree');
});
