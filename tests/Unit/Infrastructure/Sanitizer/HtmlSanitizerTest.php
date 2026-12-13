<?php

declare(strict_types=1);

use App\Domain\Extraction\Sanitizer;
use App\Infrastructure\Sanitizer\HtmlSanitizerAdapter;

it('removes scripts and event handlers', function (): void {
    $html = new HtmlSanitizerAdapter()->sanitize('<p onclick="x()">ok</p><script>alert(1)</script><a href="javascript:x">x</a>');

    expect($html)->toContain('<p>ok</p>')
        ->not->toContain('script')
        ->not->toContain('onclick')
        ->not->toContain('javascript:');
});

it('keeps the article allowlist', function (): void {
    $input = '<h2>Head</h2><p><em>e</em> <strong>s</strong> <code>c</code></p><blockquote>q</blockquote>'
        .'<ul><li>one</li></ul><figure><img src="https://x.test/a.jpg" alt="a" width="10" height="20"><figcaption>cap</figcaption></figure>'
        .'<table><thead><tr><th>h</th></tr></thead><tbody><tr><td>d</td></tr></tbody></table><pre>p</pre>';
    $html = new HtmlSanitizerAdapter()->sanitize($input);

    expect($html)->toContain('<h2>Head</h2>')
        ->toContain('<em>e</em>')
        ->toContain('<blockquote>q</blockquote>')
        ->toContain('<li>one</li>')
        ->toContain('<img src="https://x.test/a.jpg" alt="a" width="10" height="20" />')
        ->toContain('<figcaption>cap</figcaption>')
        ->toContain('<td>d</td>')
        ->toContain('<pre>p</pre>');
});

it('adds rel noopener to links and keeps safe hrefs', function (): void {
    $html = new HtmlSanitizerAdapter()->sanitize('<a href="https://example.com/" title="t">x</a>');

    expect($html)->toContain('href="https://example.com/"')
        ->toContain('title="t"')
        ->toContain('rel="noopener noreferrer"');
});

it('drops iframes, styles and forms', function (): void {
    $html = new HtmlSanitizerAdapter()->sanitize('<iframe src="https://x.test"></iframe><style>p{}</style><form><input></form><p style="color:red">t</p>');

    expect($html)->toBe('<p>t</p>');
});

it('keeps the text of unknown wrapper elements', function (): void {
    expect(new HtmlSanitizerAdapter()->sanitize('<article><section><p>inner</p></section></article>'))->toContain('<p>inner</p>');
});

it('handles articles longer than the library default limit', function (): void {
    $html = '<p>'.str_repeat('Long article text. ', 3000).'</p>';

    expect(mb_strlen(new HtmlSanitizerAdapter()->sanitize($html)))->toBeGreaterThan(50000);
});

it('is bound as the sanitizer port', function (): void {
    expect(app(Sanitizer::class))->toBeInstanceOf(HtmlSanitizerAdapter::class);
});

it('never leaks the text of raw-text elements', function (): void {
    $html = new HtmlSanitizerAdapter()->sanitize('<p>a</p><script>alert(1)</script><SCRIPT type="x">steal()</SCRIPT ><noscript>ns</noscript><template>tpl</template><title>t</title><style>body{}');

    expect($html)->toBe('<p>a</p>');
});
