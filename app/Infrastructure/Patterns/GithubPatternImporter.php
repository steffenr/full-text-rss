<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchFailure;
use App\Domain\Http\FetchOptions;
use App\Domain\Url\InvalidUrl;
use App\Domain\Url\Url;

/**
 * Downloads the upstream pattern archive through the SSRF-guarded fetcher.
 */
final readonly class GithubPatternImporter
{
    public function __construct(private Fetcher $fetcher) {}

    /**
     * @return string zip archive bytes
     *
     * @throws PatternImportError
     */
    public function fetchArchive(string $url): string
    {
        try {
            $target = Url::fromUserInput($url);
        } catch (InvalidUrl) {
            throw new PatternImportError('The configured archive URL is not valid.');
        }

        $page = $this->fetcher->fetch($target, new FetchOptions(raw: true));

        if ($page instanceof FetchFailure) {
            throw new PatternImportError('Download failed: '.$page->message.'.');
        }

        if ($page->body === '') {
            throw new PatternImportError('Download failed: the archive is empty.');
        }

        return $page->body;
    }
}
