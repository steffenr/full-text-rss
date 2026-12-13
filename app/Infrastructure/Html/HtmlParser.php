<?php

declare(strict_types=1);

namespace App\Infrastructure\Html;

use App\Domain\Html\HtmlParseFailed;
use DOMDocument;
use DOMDocumentFragment;
use DOMDocumentType;
use DOMElement;
use Masterminds\HTML5;
use Throwable;

/**
 * Turns UTF-8 markup into a DOM. Input is always treated as UTF-8 (the
 * fetcher has already decoded it), whatever a meta tag claims. Never emits
 * PHP warnings.
 */
final class HtmlParser
{
    public const string HTML5 = 'html5php';

    public const string LIBXML = 'libxml';

    private const string EMPTY_DOCUMENT = '<!DOCTYPE html><html><head></head><body></body></html>';

    public function parse(string $html, string $parser = self::HTML5): DOMDocument
    {
        if (trim($html) === '') {
            $html = self::EMPTY_DOCUMENT;
        }

        try {
            return $parser === self::LIBXML ? $this->libxml($html) : $this->html5($html);
        } catch (Throwable $exception) {
            throw HtmlParseFailed::because($exception->getMessage(), $exception);
        }
    }

    /**
     * Parse a fragment and import its nodes into the given document.
     */
    public function fragment(string $html, DOMDocument $into): DOMDocumentFragment
    {
        $parsed = self::html5Parser()->parseFragment($html, ['encoding' => 'UTF-8']);
        $fragment = $into->createDocumentFragment();

        foreach (iterator_to_array($parsed->childNodes) as $child) {
            $fragment->appendChild($into->importNode($child, true));
        }

        return $fragment;
    }

    public static function html5Parser(): HTML5
    {
        return new HTML5(['disable_html_ns' => true]);
    }

    private function html5(string $html): DOMDocument
    {
        if (preg_match('/<(?:html|head|body)[\s>]/i', $html) !== 1) {
            $html = '<!DOCTYPE html><html><body>'.$html.'</body></html>';
        }

        $document = self::html5Parser()->loadHTML($html, ['encoding' => 'UTF-8']);
        $this->ensureBody($document);

        return $document;
    }

    /**
     * Browsers always synthesise html and body; masterminds does not for
     * fragment-like input. Later stages rely on both.
     */
    private function ensureBody(DOMDocument $document): void
    {
        $root = $document->getElementsByTagName('html')->item(0);

        if (! $root instanceof DOMElement) {
            $root = $document->createElement('html');

            foreach (iterator_to_array($document->childNodes) as $child) {
                if (! $child instanceof DOMDocumentType) {
                    $root->appendChild($child);
                }
            }

            $document->appendChild($root);
        }

        if ($document->getElementsByTagName('body')->length > 0) {
            return;
        }

        $body = $document->createElement('body');

        foreach (iterator_to_array($root->childNodes) as $child) {
            if ($child->nodeName !== 'head') {
                $body->appendChild($child);
            }
        }

        $root->appendChild($body);
    }

    /**
     * libxml guesses encodings from meta tags; encoding every non-ASCII code
     * point as a numeric reference makes the guess irrelevant.
     */
    private function libxml(string $html): DOMDocument
    {
        $encoded = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML($encoded, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $document->encoding = 'UTF-8';

        return $document;
    }
}
