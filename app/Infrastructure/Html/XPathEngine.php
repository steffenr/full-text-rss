<?php

declare(strict_types=1);

namespace App\Infrastructure\Html;

use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * XPath without warnings: site patterns are user-supplied, so an invalid
 * expression yields "no match" (or false from compile), never a PHP warning.
 */
final class XPathEngine
{
    public function compile(string $expression): bool
    {
        if (trim($expression) === '') {
            return false;
        }

        return $this->silently(fn (): mixed => new DOMXPath(new DOMDocument)->evaluate($expression)) !== false;
    }

    /**
     * @return list<DOMNode>
     */
    public function query(DOMXPath $xpath, string $expression, ?DOMNode $context = null): array
    {
        if (trim($expression) === '') {
            return [];
        }

        $nodes = $this->silently(fn (): mixed => $xpath->query($expression, $context));

        if (! $nodes instanceof \DOMNodeList) {
            return [];
        }

        $result = [];

        foreach ($nodes as $node) {
            if ($node instanceof DOMNode) {
                $result[] = $node;
            }
        }

        return $result;
    }

    /**
     * @param  callable(): mixed  $operation
     */
    private function silently(callable $operation): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $operation();
        } catch (\Error) {
            return false;
        } finally {
            restore_error_handler();
        }
    }
}
