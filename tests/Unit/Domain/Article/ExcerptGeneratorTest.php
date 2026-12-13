<?php

declare(strict_types=1);

use App\Domain\Article\ExcerptGenerator;

it('excerpts 55 words with ellipsis', function (): void {
    $excerpt = new ExcerptGenerator()->generate('<p>'.str_repeat('word ', 80).'</p>');

    expect(str_word_count(rtrim($excerpt, '…')))->toBe(55)
        ->and($excerpt)->toEndWith('…');
});

it('returns short text unchanged and without ellipsis', function (): void {
    expect(new ExcerptGenerator()->generate('<p>Just a few words.</p>'))->toBe('Just a few words.');
});

it('separates block elements and decodes entities', function (): void {
    expect(new ExcerptGenerator()->generate('<h2>Title</h2><p>Fish &amp; chips</p><ul><li>one</li><li>two</li></ul>'))
        ->toBe('Title Fish & chips one two');
});

it('ignores script and style content', function (): void {
    expect(new ExcerptGenerator()->generate('<style>p{}</style><p>Visible</p><script>hidden()</script>'))->toBe('Visible');
});

it('honours a custom word count', function (): void {
    expect(new ExcerptGenerator()->generate('one two three four five', 3))->toBe('one two three…');
});

it('handles multibyte words', function (): void {
    expect(new ExcerptGenerator()->generate('Grüße aus Köln, 日本 und mehr', 3))->toBe('Grüße aus Köln,…');
});

it('returns an empty string for empty input', function (): void {
    expect(new ExcerptGenerator()->generate('   '))->toBe('');
});
