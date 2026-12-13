<?php

declare(strict_types=1);

namespace App\Infrastructure\Html;

use DOMDocument;
use DOMNode;

final class HtmlSerializer
{
    /**
     * Outer HTML of a node, or the whole document when the node is one.
     */
    public function outer(DOMNode $node, bool $html5 = true): string
    {
        if ($html5) {
            return HtmlParser::html5Parser()->saveHTML($node);
        }

        $document = $node instanceof DOMDocument ? $node : $node->ownerDocument;

        if ($document === null) {
            return '';
        }

        $html = $node instanceof DOMDocument ? $document->saveHTML() : $document->saveHTML($node);

        return $html === false ? '' : $html;
    }

    public function inner(DOMNode $node, bool $html5 = true): string
    {
        $html = '';

        foreach ($node->childNodes as $child) {
            $html .= $this->outer($child, $html5);
        }

        return $html;
    }
}
