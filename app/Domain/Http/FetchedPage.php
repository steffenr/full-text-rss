<?php

declare(strict_types=1);

namespace App\Domain\Http;

use App\Domain\Url\Url;

/**
 * A successfully fetched response, decoded to UTF-8. The effective URL is the
 * final hop after redirects and is the base for resolving relative references.
 */
final readonly class FetchedPage
{
    /**
     * @param  array<string, list<string>>  $headers  lowercased header names
     */
    public function __construct(
        public Url $requestedUrl,
        public Url $effectiveUrl,
        public int $status,
        public array $headers,
        public string $body,
        public string $contentType,
    ) {}

    /**
     * A page that was supplied rather than fetched: `inputhtml`, the admin
     * test tool, and tests.
     */
    public static function fromHtml(string $html, Url $url): self
    {
        $contentType = 'text/html; charset=UTF-8';

        return new self($url, $url, 200, ['content-type' => [$contentType]], $html, $contentType);
    }
}
