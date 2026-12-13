<?php

declare(strict_types=1);

use App\Domain\Extraction\LanguageDetector;
use App\Infrastructure\Language\LanguageDetectorAdapter;

it('respects language modes', function (): void {
    $detector = new LanguageDetectorAdapter;

    expect($detector->detect('Das ist ein deutscher Satz über Bücher und Häuser.', null, 2))->toBe('de')
        ->and($detector->detect('ignored', 'fr', 1))->toBe('fr')
        ->and($detector->detect('x', 'fr', 0))->toBeNull();
});

it('prefers the declared language in mode 2', function (): void {
    expect(new LanguageDetectorAdapter()->detect('This sentence is clearly written in English, not French.', 'fr', 2))->toBe('fr');
});

it('always detects in mode 3', function (): void {
    expect(new LanguageDetectorAdapter()->detect('This sentence is clearly written in English, not in French at all.', 'fr', 3))->toBe('en');
});

it('falls back to the declared language when the sample is too short', function (): void {
    $detector = new LanguageDetectorAdapter;

    expect($detector->detect('Kurz.', 'de', 3))->toBe('de')
        ->and($detector->detect('Kurz.', null, 3))->toBeNull()
        ->and($detector->detect('Kurz.', null, 2))->toBeNull();
});

it('normalises declared tags to iso 639-1', function (string $declared, ?string $expected): void {
    expect(new LanguageDetectorAdapter()->detect('', $declared, 1))->toBe($expected);
})->with([
    ['en-US', 'en'],
    ['DE_de', 'de'],
    ['pt-BR', 'pt'],
    ['english', null],
    ['', null],
]);

it('maps regional detector codes to iso 639-1', function (): void {
    expect(new LanguageDetectorAdapter()->detect('Isto é uma frase escrita em português, com muitas palavras e acentuação.', null, 3))->toBe('pt');
});

it('treats unknown modes as mode 2', function (): void {
    expect(new LanguageDetectorAdapter()->detect('ignored', 'it', 9))->toBe('it');
});

it('is bound as the language detector port', function (): void {
    expect(app(LanguageDetector::class))->toBeInstanceOf(LanguageDetectorAdapter::class);
});
