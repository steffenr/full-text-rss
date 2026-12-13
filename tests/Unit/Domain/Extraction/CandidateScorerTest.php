<?php

declare(strict_types=1);

use App\Domain\Extraction\Candidate;
use App\Domain\Extraction\CandidateScorer;
use App\Infrastructure\Html\HtmlDocument;

it('scores an article above navigation', function (): void {
    $doc = HtmlDocument::fromHtml(htmlFixture('nav-heavy.html'));
    $ranked = new CandidateScorer()->rank($doc);

    expect($ranked[0]->node->nodeName)->toBeIn(['article', 'div', 'main'])
        ->and($ranked[0]->textLength)->toBeGreaterThan(500)
        ->and($ranked[0]->node->attributes?->getNamedItem('class')?->nodeValue)->toBe('entry-content');
});

it('ranks in descending score order', function (): void {
    $ranked = new CandidateScorer()->rank(HtmlDocument::fromHtml(htmlFixture('blog.html')));
    $scores = array_map(fn (Candidate $candidate): float => $candidate->score, $ranked);
    $sorted = $scores;
    rsort($sorted);

    expect($ranked)->not->toBeEmpty()->and($scores)->toBe($sorted);
});

it('penalises negative class names', function (): void {
    $text = '<p>'.str_repeat('Plenty of ordinary prose, with commas, in it. ', 6).'</p>';
    $doc = HtmlDocument::fromHtml('<div class="article-body">'.$text.'</div><div class="comments">'.$text.'</div>');
    $scorer = new CandidateScorer;

    expect($scorer->score($doc->first('//div[@class="article-body"]')))
        ->toBeGreaterThan($scorer->score($doc->first('//div[@class="comments"]')));
});

it('penalises link density', function (): void {
    $prose = str_repeat('Some words, here and there. ', 8);
    $doc = HtmlDocument::fromHtml('<div id="a"><p>'.$prose.'</p></div><div id="b"><p><a href="/x">'.$prose.'</a></p></div>');
    $ranked = new CandidateScorer()->rank($doc);
    $scorer = new CandidateScorer;

    expect($scorer->score($doc->first('//div[@id="a"]')))->toBeGreaterThan($scorer->score($doc->first('//div[@id="b"]')));
});

it('is deterministic', function (): void {
    $first = array_map(fn (Candidate $c): string => $c->node->getNodePath() ?? '', new CandidateScorer()->rank(HtmlDocument::fromHtml(htmlFixture('news.html'))));
    $second = array_map(fn (Candidate $c): string => $c->node->getNodePath() ?? '', new CandidateScorer()->rank(HtmlDocument::fromHtml(htmlFixture('news.html'))));

    expect($first)->toBe($second);
});

it('reports text length and link density on candidates', function (): void {
    $doc = HtmlDocument::fromHtml('<article><p>Hello world, this is text.</p><p><a href="/">link</a> text</p></article>');
    $candidate = new CandidateScorer()->rank($doc)[0];

    expect($candidate->node->nodeName)->toBe('article')
        ->and($candidate->textLength)->toBeGreaterThan(20)
        ->and($candidate->linkDensity)->toBeGreaterThan(0.0)->toBeLessThan(0.5);
});
