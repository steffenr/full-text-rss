<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Parity\ParityExpectation;
use App\Domain\Url\Url;
use App\Domain\Url\UrlResolver;
use App\Infrastructure\Http\CharsetDecoder;
use App\Infrastructure\Http\MetaRefresh;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

/**
 * Dev-only: captures parity fixtures from the legacy oracle (a separately
 * running, gitignored legacy install). Stores the page, the oracle's raw
 * JSON and an expectations file; hand-labelled boilerplate markers and
 * min_recall survive re-capture. URLs come from the operator's list file,
 * never from request input.
 */
final class CaptureParityFixtures extends Command
{
    /**
     * @var string
     */
    #[\Override]
    protected $signature = 'ftr:parity:capture
        {urls : File with one URL per line (# comments allowed)}
        {--oracle=https://ftr-legacy.ddev.site : Base URL of the legacy oracle}
        {--out=tests/Fixtures/parity : Fixture directory}';

    /**
     * @var string
     */
    #[\Override]
    protected $description = 'Capture parity fixtures (page + legacy oracle output) for the extraction quality gate';

    public function handle(CharsetDecoder $decoder): int
    {
        $list = $this->argument('urls');

        if (! is_file($list)) {
            $this->error('URL list not found.');

            return self::FAILURE;
        }

        $out = rtrim((string) $this->option('out'), '/');
        $oracle = rtrim((string) $this->option('oracle'), '/');
        $failures = 0;

        foreach ($this->urls($list) as $url) {
            try {
                $slug = $this->capture($url, $oracle, $out, $decoder);
                $this->info('captured '.$slug);
            } catch (RuntimeException|ConnectionException|JsonException $exception) {
                $failures++;
                $this->error(sprintf('failed %s: %s', $url, $exception->getMessage()));
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function urls(string $list): array
    {
        $lines = array_map(trim(...), file($list) ?: []);

        return array_values(array_filter($lines, static fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#')));
    }

    /**
     * @throws ConnectionException|JsonException
     */
    private function capture(string $url, string $oracle, string $out, CharsetDecoder $decoder): string
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('not an http(s) URL');
        }

        $page = $this->fetchFollowingRefresh($url);

        $legacy = Http::timeout(120)->get($oracle.'/extract.php?url='.rawurlencode($url));

        if (! $legacy->successful() || ! is_array($legacy->json())) {
            throw new RuntimeException('oracle returned HTTP '.$legacy->status());
        }

        /** @var array<string, mixed> $data */
        $data = $legacy->json();

        if ($this->text($this->field($data, 'content') ?? '') === '') {
            throw new RuntimeException('oracle extracted no content; not a usable reference');
        }

        $slug = $this->slug($url);
        $dir = $out.'/'.$slug;

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('cannot create '.$dir);
        }

        $previous = $this->previous($dir.'/expectations.json');

        file_put_contents($dir.'/page.html', $decoder->toUtf8($page->body(), ['content-type' => $page->header('Content-Type')]));
        file_put_contents($dir.'/legacy.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
        file_put_contents($dir.'/expectations.json', json_encode([
            'url' => $url,
            'title' => $this->field($data, 'title'),
            'author' => $this->field($data, 'author'),
            'date' => $this->field($data, 'date'),
            'language' => $this->field($data, 'language'),
            'expected_text' => $this->text($this->field($data, 'content') ?? ''),
            'boilerplate_markers' => $previous['boilerplate_markers'] ?? [],
            'min_recall' => $previous['min_recall'] ?? ParityExpectation::DEFAULT_MIN_RECALL,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");

        return $slug;
    }

    /**
     * The page, following up to five `<meta http-equiv="refresh">` redirect
     * pages the way the fetcher does, so the stored page is the article.
     */
    private function fetchFollowingRefresh(string $url): Response
    {
        $resolver = new UrlResolver;

        for ($hop = 0; ; $hop++) {
            $page = Http::timeout(30)->get($url);

            if (! $page->successful()) {
                throw new RuntimeException('page returned HTTP '.$page->status());
            }

            $target = $hop < 5 ? MetaRefresh::target($page->body()) : null;
            $next = $target === null ? null : $resolver->resolve(Url::fromString($url), $target);

            if (! $next instanceof Url) {
                return $page;
            }

            $url = (string) $next;
        }
    }

    /**
     * Host + path, lowercased, runs of non-alphanumerics collapsed to "-".
     */
    private function slug(string $url): string
    {
        $parts = parse_url($url);
        $raw = ($parts['host'] ?? '').($parts['path'] ?? '');

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($raw)), '-');
    }

    /**
     * @return array{boilerplate_markers?: list<string>, min_recall?: float}
     */
    private function previous(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data)) {
            return [];
        }

        $kept = [];

        if (is_array($data['boilerplate_markers'] ?? null)) {
            $kept['boilerplate_markers'] = array_values(array_filter($data['boilerplate_markers'], is_string(...)));
        }

        if (is_numeric($data['min_recall'] ?? null)) {
            $kept['min_recall'] = (float) $data['min_recall'];
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function field(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function text(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
