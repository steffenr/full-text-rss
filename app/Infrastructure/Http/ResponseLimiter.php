<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Aborts a transfer as soon as it is known to exceed the byte limit: on the
 * declared Content-Length, or while the body streams in.
 */
final class ResponseLimiter
{
    public private(set) bool $exceeded = false;

    public function __construct(private readonly int $maxBytes) {}

    public function onHeaders(ResponseInterface $response): void
    {
        if ($this->declaredTooLarge($response->getHeaderLine('Content-Length'))) {
            $this->abort();
        }
    }

    public function onProgress(int|float $expected, int|float $downloaded): void
    {
        if ($downloaded > $this->maxBytes) {
            $this->abort();
        }
    }

    public function declaredTooLarge(string $contentLength): bool
    {
        return ctype_digit($contentLength) && (int) $contentLength > $this->maxBytes;
    }

    public function bodyTooLarge(string $body): bool
    {
        return strlen($body) > $this->maxBytes;
    }

    private function abort(): never
    {
        $this->exceeded = true;

        throw new RuntimeException(sprintf('Response exceeds %d bytes', $this->maxBytes));
    }
}
