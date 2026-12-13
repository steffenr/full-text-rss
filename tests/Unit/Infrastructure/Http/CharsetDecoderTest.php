<?php

declare(strict_types=1);

use App\Infrastructure\Http\CharsetDecoder;

it('decodes from headers, meta, and bom', function (): void {
    $decoder = new CharsetDecoder;

    expect($decoder->toUtf8(mb_convert_encoding('Grüße', 'ISO-8859-1', 'UTF-8'), ['content-type' => ['text/html; charset=iso-8859-1']]))->toBe('Grüße')
        ->and($decoder->toUtf8('<meta charset="shift_jis">'.mb_convert_encoding('日本', 'SJIS', 'UTF-8')))->toBe('<meta charset="shift_jis">日本')
        ->and($decoder->toUtf8("\xEF\xBB\xBFhello"))->toBe('hello');
});

it('replaces invalid bytes instead of failing', function (): void {
    $decoded = new CharsetDecoder()->toUtf8("ok \xFF bad");

    expect($decoded)->toContain('ok')->toContain('bad')
        ->and(mb_check_encoding($decoded, 'UTF-8'))->toBeTrue();
});

it('reads the http-equiv meta form', function (): void {
    $html = '<meta http-equiv="Content-Type" content="text/html; charset=windows-1252"><p>'."\x93quoted\x94".'</p>';

    expect(new CharsetDecoder()->toUtf8($html))->toContain('“quoted”');
});

it('prefers the header over the meta declaration', function (): void {
    $html = '<meta charset="iso-8859-1"><p>Grüße</p>';

    expect(new CharsetDecoder()->toUtf8($html, ['content-type' => ['text/html; charset=utf-8']]))->toContain('Grüße');
});

it('decodes xml by its prolog and rewrites the prolog to utf-8', function (): void {
    $xml = '<?xml version="1.0" encoding="ISO-8859-1"?><rss><title>'.mb_convert_encoding('Café', 'ISO-8859-1', 'UTF-8').'</title></rss>';

    expect(new CharsetDecoder()->toUtf8($xml))
        ->toBe('<?xml version="1.0" encoding="UTF-8"?><rss><title>Café</title></rss>');
});

it('decodes utf-16 with a bom', function (): void {
    expect(new CharsetDecoder()->toUtf8("\xFF\xFE".mb_convert_encoding('héllo', 'UTF-16LE', 'UTF-8')))->toBe('héllo');
});

it('falls back for unknown charset names', function (): void {
    expect(new CharsetDecoder()->toUtf8('plain ascii', ['content-type' => ['text/html; charset=x-made-up']]))->toBe('plain ascii');
});

it('strips control characters but keeps whitespace', function (): void {
    expect(new CharsetDecoder()->toUtf8("a\x00b\x07c\td\ne"))->toBe("abc\td\ne");
});
