<?php

declare(strict_types=1);

namespace App\Infrastructure\Sanitizer;

use App\Domain\Extraction\Sanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Article allowlist on top of symfony/html-sanitizer. Unknown elements are
 * unwrapped (text kept); executable or embedding elements are dropped whole.
 */
final readonly class HtmlSanitizerAdapter implements Sanitizer
{
    private const int MAX_INPUT_BYTES = 5_000_000;

    /**
     * @var list<string>
     */
    private const array PLAIN_ELEMENTS = [
        'p', 'br', 'hr', 'em', 'strong', 'i', 'b', 'u', 's', 'sub', 'sup', 'blockquote', 'pre', 'code',
        'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'caption', 'div', 'span',
    ];

    /**
     * @var list<string>
     */
    private const array DROPPED_ELEMENTS = [
        'script', 'style', 'noscript', 'template', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'math', 'head', 'title',
        'link', 'meta', 'base', 'audio', 'video', 'canvas',
    ];

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = new HtmlSanitizerConfig()
            ->defaultAction(HtmlSanitizerAction::Block)
            ->withMaxInputLength(self::MAX_INPUT_BYTES)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowElement('a', ['href', 'title'])
            ->allowElement('img', ['src', 'srcset', 'sizes', 'alt', 'title', 'width', 'height'])
            ->allowElement('th', ['colspan', 'rowspan', 'scope'])
            ->allowElement('td', ['colspan', 'rowspan'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        foreach (self::PLAIN_ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /**
     * In body context symfony applies the default action (here: Block) to
     * head-only elements such as style and title, which would leak their
     * text; raw-text elements are therefore removed first, ending at the
     * first matching close tag as the HTML tokenizer does (or at the end).
     */
    public function sanitize(string $html): string
    {
        $html = preg_replace(
            '/<(script|style|noscript|template|title|textarea|xmp|iframe|noembed|noframes)\b[^>]*>.*?(?:<\/\1\s*>|$)/is',
            '',
            $html,
        );

        // Fail closed: a PCRE failure (e.g. backtrack limit) yields no content.
        if ($html === null) {
            return '';
        }

        return trim($this->sanitizer->sanitize($html));
    }
}
