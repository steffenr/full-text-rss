<?php

declare(strict_types=1);

use App\Application\GenerateFeed\FeedSettings;
use App\Application\GenerateFeed\GenerateFeedCommand;
use App\Application\GenerateFeed\GenerateFeedHandler;
use App\Domain\Extraction\Sanitizer;
use App\Domain\Url\HostResolver;
use App\Http\Requests\FeedRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FixedResolver;

beforeEach(function (): void {
    $this->app->instance(HostResolver::class, new FixedResolver(['93.184.216.34']));
    $empty = sys_get_temp_dir().'/ftr-empty-patterns';
    is_dir($empty) || mkdir($empty);
    config([
        'site-patterns.standard_path' => $empty,
        'site-patterns.custom_path' => $empty,
        'fulltext.message_prepend' => '',
        'fulltext.message_append' => '',
    ]);
});

function feedHandler(): GenerateFeedHandler
{
    return app(GenerateFeedHandler::class);
}

/**
 * @param  array<string, mixed>  $input
 */
function feedCommand(array $input): GenerateFeedCommand
{
    return new GenerateFeedCommand(FeedRequest::fromArray($input), 'https://ftr.test/makefulltextfeed.php?url=x');
}

function articleHtml(string $text, string $lang = 'en', string $title = 'Extracted Title'): string
{
    return '<html lang="'.$lang.'"><head><title>'.$title.'</title></head><body><article><h1>'.$title.'</h1>'
        .'<p>'.$text.' This paragraph has enough words, commas, and length to be chosen as the article body.</p>'
        .'<p>A second paragraph keeps the detector confident, with more words, more commas, and more text.</p></article></body></html>';
}

function rssFeed(): string
{
    return (string) file_get_contents(__DIR__.'/../../Fixtures/feeds/rss2.xml');
}

it('turns a feed into full-text items', function (): void {
    Http::fake([
        'news.example.com/feed' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml']),
        'news.example.com/2026/first' => Http::response(articleHtml('First full text.')),
        'news.example.com/2026/second' => Http::response(articleHtml('Second full text.')),
    ]);

    $result = feedHandler()->handle(feedCommand(['url' => 'https://news.example.com/feed', 'max' => '2']));
    $items = $result->feed->items;

    expect($items)->toHaveCount(2)
        ->and($items[0]->content)->toContain('First full text.')
        ->and($items[1]->content)->toContain('Second full text.')
        ->and($items[0]->title)->toBe('First story')
        ->and($items[0]->link)->toBe('https://news.example.com/2026/first')
        ->and($items[0]->guid)->toBe('https://news.example.com/2026/first')
        ->and($items[0]->categories)->toBe(['Science', 'History'])
        ->and($items[0]->enclosures)->not->toBeEmpty()
        ->and($items[0]->date?->format('Y-m-d'))->toBe('2026-01-02')
        ->and($result->feed->title)->toBe('Example News')
        ->and($result->feed->selfUrl)->toBe('https://ftr.test/makefulltextfeed.php?url=x')
        ->and($result->extractionFailed)->toBeFalse();
});

it('skips items without permalinks and duplicates', function (): void {
    Http::fake([
        'links.example.com/feed' => Http::response((string) file_get_contents(__DIR__.'/../../Fixtures/feeds/no-links.xml'), 200, ['Content-Type' => 'text/xml']),
        'links.example.com/valid' => Http::response(articleHtml('Valid text.')),
    ]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://links.example.com/feed']))->feed->items)->toHaveCount(1);
});

it('caps max at the configured limit and hard cap', function (): void {
    config(['fulltext.max_entries' => 10, 'fulltext.max_entries_with_key' => 80]);
    Http::fake([
        'huge.example.com/feed' => Http::response((string) file_get_contents(__DIR__.'/../../Fixtures/feeds/huge.xml'), 200, ['Content-Type' => 'text/xml']),
        'huge.example.com/items/*' => Http::response(articleHtml('Item text.')),
    ]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://huge.example.com/feed', 'max' => '999']))->feed->items)->toHaveCount(10)
        ->and(feedHandler()->handle(feedCommand(['url' => 'https://huge.example.com/feed', 'max' => '999']), validKey: true)->feed->items)->toHaveCount(50);
});

it('fetches item pages in one concurrent batch', function (): void {
    Http::fake([
        'news.example.com/feed' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml']),
        'news.example.com/*' => Http::response(articleHtml('Body.')),
    ]);

    feedHandler()->handle(feedCommand(['url' => 'https://news.example.com/feed']));

    Http::assertSentCount(3);
});

it('keeps failed items with the error message unless exclude-on-fail', function (): void {
    Http::fake(['x.test/*' => Http::response('<html></html>')]);

    $kept = feedHandler()->handle(feedCommand(['url' => 'https://x.test/article']));
    $dropped = feedHandler()->handle(feedCommand(['url' => 'https://x.test/article', 'exc' => '1']));

    expect($kept->feed->items)->toHaveCount(1)
        ->and($kept->feed->items[0]->content)->toContain('[unable to retrieve full-text content]')
        ->and($kept->extractionFailed)->toBeTrue()
        ->and($dropped->feed->items)->toBeEmpty();
});

it('lets forced config override the request', function (): void {
    config(['fulltext.exclude_items_on_fail' => false]);
    Http::fake(['x.test/*' => Http::response('<html></html>')]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://x.test/article', 'exc' => '1']))->feed->items)->toHaveCount(1);
});

it('prepends and appends configured messages without a key only', function (): void {
    config(['fulltext.message_prepend' => '<p>pre</p>', 'fulltext.message_append' => '<p>post</p>']);
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    $withoutKey = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']))->feed->items[0]->content;
    $withKey = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']), validKey: true)->feed->items[0]->content;

    expect($withoutKey)->toStartWith('<p>pre</p>')->toEndWith('<p>post</p>')
        ->and($withKey)->not->toContain('<p>pre</p>');
});

it('turns a single page into a one-item feed', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    $result = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']));
    $item = $result->feed->items[0];

    expect($result->feed->items)->toHaveCount(1)
        ->and($result->feed->title)->toBe('A Sample Article')
        ->and($item->title)->toBe('A Sample Article')
        ->and($item->link)->toBe('https://x.test/a')
        ->and($item->content)->toContain('First paragraph')
        ->and($item->author)->toBe('Ada Lovelace')
        ->and($item->language)->toBe('en');
});

it('treats a feed as a page when accept is html', function (): void {
    Http::fake(['news.example.com/*' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml'])]);

    $result = feedHandler()->handle(feedCommand(['url' => 'https://news.example.com/feed', 'accept' => 'html']));

    expect($result->feed->items)->toHaveCount(1);
    Http::assertSentCount(1);
});

it('emits a one-item error feed when the input cannot be fetched', function (): void {
    Http::fake(['x.test/*' => Http::response('', 500)]);

    $result = feedHandler()->handle(feedCommand(['url' => 'https://x.test/feed']));

    expect($result->feed->items)->toHaveCount(1)
        ->and($result->feed->items[0]->content)->toContain('[unable to retrieve full-text content]')
        ->and($result->warnings)->not->toBeEmpty()
        ->and($result->extractionFailed)->toBeTrue();
});

it('emits no items for a failed input when accept is html', function (): void {
    Http::fake(['x.test/*' => Http::response('', 500)]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'accept' => 'html']))->feed->items)->toBeEmpty();
});

it('fails a feed request whose input is not a feed', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    $result = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'accept' => 'feed']));

    expect($result->feed->items)->toHaveCount(1)
        ->and($result->feed->items[0]->content)->toContain('[unable to retrieve full-text content]');
});

it('adds an excerpt only when summary is requested', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']))->feed->items[0]->excerpt)->toBeNull()
        ->and(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'summary' => '1']))->feed->items[0]->excerpt)->toStartWith('A Sample Article By Ada Lovelace First paragraph');
});

it('replaces the content with the excerpt when content is off', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    $item = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'content' => '0']))->feed->items[0];

    expect($item->content)->not->toContain('<p>')
        ->and($item->excerpt)->toBe($item->content);
});

it('sanitizes only when xss filtering is on', function (): void {
    $this->app->instance(Sanitizer::class, new class implements Sanitizer
    {
        public function sanitize(string $html): string
        {
            return '<p>sanitized</p>';
        }
    });
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'xss' => '1']))->feed->items[0]->content)->toBe('<p>sanitized</p>')
        ->and(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']))->feed->items[0]->content)->not->toBe('<p>sanitized</p>');
});

it('applies the language mode', function (): void {
    Http::fake(['x.test/*' => Http::response(articleHtml('Text.', 'fr'))]);

    expect(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'lang' => '0']))->feed->items[0]->language)->toBeNull()
        ->and(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'lang' => '1']))->feed->items[0]->language)->toBe('fr')
        ->and(feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'lang' => '3']))->feed->items[0]->language)->toBe('en');
});

it('uses the extracted title when asked', function (): void {
    Http::fake([
        'news.example.com/feed' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml']),
        'news.example.com/*' => Http::response(articleHtml('Body.', title: 'From The Page')),
    ]);

    $items = feedHandler()->handle(feedCommand(['url' => 'https://news.example.com/feed', 'use_extracted_title' => '1']))->feed->items;

    expect($items[0]->title)->toBe('From The Page');
});

it('uses the effective url when asked', function (): void {
    Http::fake([
        'x.test/old' => Http::response('', 301, ['Location' => 'https://x.test/new']),
        'x.test/new' => Http::response(htmlFixture('article.html')),
    ]);

    $default = feedHandler()->handle(feedCommand(['url' => 'https://x.test/old']))->feed->items[0];
    $effective = feedHandler()->handle(feedCommand(['url' => 'https://x.test/old', 'use_effective_url' => '1']))->feed->items[0];

    expect($default->link)->toBe('https://x.test/old')
        ->and($default->effectiveUrl)->toBe('https://x.test/new')
        ->and($effective->link)->toBe('https://x.test/new');
});

it('marks or removes native ads', function (): void {
    $patterns = sys_get_temp_dir().'/ftr-native-ad-patterns';
    is_dir($patterns) || mkdir($patterns);
    file_put_contents($patterns.'/x.test.txt', "native_ad_clue: //div[@class='sponsored']\n");
    config(['site-patterns.custom_path' => $patterns]);
    Http::fake(['x.test/*' => Http::response(str_replace('</article>', '</article><div class="sponsored">Ad</div>', articleHtml('Paid.')))]);

    $marked = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']))->feed->items;
    config(['fulltext.remove_native_ads' => true]);
    $removed = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']))->feed->items;

    expect($marked[0]->type)->toBe('native-ad')->and($removed)->toBeEmpty();
});

it('sends pattern http headers with the input request', function (): void {
    $patterns = sys_get_temp_dir().'/ftr-header-patterns';
    is_dir($patterns) || mkdir($patterns);
    file_put_contents($patterns.'/x.test.txt', "http_header(cookie): consent=yes\n");
    config(['site-patterns.custom_path' => $patterns]);
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']));

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Cookie', 'consent=yes'));
});

it('uses supplied input html instead of fetching', function (): void {
    Http::fake();

    $result = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a', 'inputhtml' => htmlFixture('article.html'), 'accept' => 'html']));

    expect($result->feed->items[0]->content)->toContain('First paragraph');
    Http::assertNothingSent();
});

it('collects debug lines', function (): void {
    Http::fake(['x.test/*' => Http::response(htmlFixture('article.html'))]);

    $debug = feedHandler()->handle(feedCommand(['url' => 'https://x.test/a']))->debug;

    expect(implode("\n", $debug))->toContain('input: page')->toContain('https://x.test/a');
});

it('stops extracting items once the request budget is spent and still returns the feed', function (): void {
    config(['security.request_budget' => 0]);
    Http::fake([
        'news.example.com/feed' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml']),
        'news.example.com/2026/*' => Http::response(articleHtml('Full text.')),
    ]);

    $result = feedHandler()->handle(feedCommand(['url' => 'https://news.example.com/feed', 'max' => '2']));

    expect($result->feed->items)->toHaveCount(2)
        ->and($result->feed->items[0]->content)->toContain('[unable to retrieve full-text content]')
        ->and($result->warnings)->not->toBeEmpty()
        ->and($result->warnings[0]->reason)->toContain('time budget');
});

it('reads the request budget from the security config', function (): void {
    config(['security.request_budget' => 45]);

    expect(app(FeedSettings::class)->requestBudget)->toBe(45.0);
});
