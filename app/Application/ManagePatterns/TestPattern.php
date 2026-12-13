<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use App\Domain\Extraction\ExtractionOptions;
use App\Domain\Extraction\LinkMode;
use App\Domain\Extraction\MultiPageAssembler;
use App\Domain\Extraction\Sanitizer;
use App\Domain\Http\FetchedPage;
use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchFailure;
use App\Domain\Http\FetchOptions;
use App\Domain\SitePattern\HostMatcher;
use App\Domain\SitePattern\PatternInfo;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;
use App\Infrastructure\Patterns\PatternFileParser;

/**
 * Runs the real fetch + extraction pipeline for one URL with either the
 * stored pattern resolution or unsaved pattern text. Never writes anything.
 */
final readonly class TestPattern
{
    public function __construct(
        private Fetcher $fetcher,
        private PatternRepository $patterns,
        private MultiPageAssembler $assembler,
        private Sanitizer $sanitizer,
        private PatternFileParser $parser = new PatternFileParser,
        private HostMatcher $matcher = new HostMatcher,
    ) {}

    /**
     * @return array{success: bool, error: ?string, title: ?string, body_preview: string, author: ?string, date: ?string, language: ?string, word_count: int, directives_used: list<string>, stripped: int, host_chain: list<string>, debug: list<string>}
     */
    public function run(string $host, Url $url, ?string $content = null): array
    {
        $unsaved = $content !== null && trim($content) !== '' ? $this->parser->parse($content) : null;
        $headers = ($unsaved ?? $this->patterns->resolve($url))->httpHeader;
        $page = $this->fetcher->fetch($url, new FetchOptions(headers: $headers));
        $chain = $this->chain($url);

        if ($page instanceof FetchFailure) {
            return $this->report(false, 'Fetch failed: '.$page->reason.($page->status !== null ? ' (HTTP '.$page->status.')' : ''), SitePattern::empty(), $chain);
        }

        $pattern = $unsaved ?? $this->patterns->resolve($page->effectiveUrl, $page->body);
        $result = $this->assembler->assemble(
            $page,
            $pattern,
            new ExtractionOptions(LinkMode::Preserve, true, false),
            fn (Url $next): FetchedPage|FetchFailure => $this->fetcher->fetch($next, new FetchOptions(headers: $pattern->httpHeader)),
        );

        $stripped = 0;

        foreach ($result->debug as $line) {
            if (preg_match('/^pattern stripped (\d+) node/', $line, $matches) === 1) {
                $stripped += (int) $matches[1];
            }
        }

        return [
            ...$this->report($result->success, $result->success ? null : 'No content extracted', $pattern, $chain, $result->debug),
            'title' => $result->title !== '' ? $result->title : null,
            'body_preview' => $result->success ? $this->sanitizer->sanitize($result->bodyHtml) : '',
            'author' => $result->author,
            'date' => $result->date?->format('Y-m-d H:i'),
            'language' => $result->language,
            'word_count' => $result->wordCount,
            'stripped' => $stripped,
        ];
    }

    /**
     * Stored pattern files that apply to the URL's host, most specific first.
     *
     * @return list<string>
     */
    private function chain(Url $url): array
    {
        return array_values(array_filter(
            $this->matcher->candidates($url->host),
            fn (string $name): bool => $this->patterns->describe($name) instanceof PatternInfo,
        ));
    }

    /**
     * @param  list<string>  $chain
     * @param  list<string>  $debug
     * @return array{success: bool, error: ?string, title: ?string, body_preview: string, author: ?string, date: ?string, language: ?string, word_count: int, directives_used: list<string>, stripped: int, host_chain: list<string>, debug: list<string>}
     */
    private function report(bool $success, ?string $error, SitePattern $pattern, array $chain, array $debug = []): array
    {
        return [
            'success' => $success,
            'error' => $error,
            'title' => null,
            'body_preview' => '',
            'author' => null,
            'date' => null,
            'language' => null,
            'word_count' => 0,
            'directives_used' => ListPatterns::directivesUsed($pattern),
            'stripped' => 0,
            'host_chain' => $chain,
            'debug' => $debug,
        ];
    }
}
