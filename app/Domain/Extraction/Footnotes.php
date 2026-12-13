<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use DOMDocument;
use DOMElement;

/**
 * Numbers unique URLs in first-seen order and renders them as a list.
 */
final class Footnotes
{
    /** @var array<string, int> */
    private array $numbers = [];

    public function number(string $url): int
    {
        return $this->numbers[$url] ??= count($this->numbers) + 1;
    }

    public function isEmpty(): bool
    {
        return $this->numbers === [];
    }

    public function render(DOMDocument $document): DOMElement
    {
        $wrapper = $document->createElement('div');
        $wrapper->setAttribute('class', 'footnotes');
        $wrapper->appendChild($document->createElement('p', 'Links:'));
        $list = $wrapper->appendChild($document->createElement('ol'));

        foreach (array_keys($this->numbers) as $url) {
            $item = $list->appendChild($document->createElement('li'));
            $link = $item->appendChild($document->createElement('a'));
            $link->setAttribute('href', $url);
            $link->appendChild($document->createTextNode($url));
        }

        return $wrapper;
    }
}
