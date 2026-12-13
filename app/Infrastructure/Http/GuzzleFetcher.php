<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Http\FetchedPage;
use App\Domain\Http\Fetcher;
use App\Domain\Http\FetchFailure;
use App\Domain\Http\FetchOptions;
use App\Domain\Url\BlockedUrl;
use App\Domain\Url\SsrfGuard;
use App\Domain\Url\Url;
use App\Domain\Url\UrlPolicy;
use App\Domain\Url\UrlResolver;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Outbound HTTP with the SSRF guard on every hop. Redirects are followed by
 * hand so each Location is resolved, checked and pinned before connecting.
 */
final readonly class GuzzleFetcher implements Fetcher
{
    /** Compressed bytes per inflate step: bounds one step's output to a few MB. */
    private const int INFLATE_CHUNK = 4096;

    private const array DEFAULT_HEADERS = [
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,application/rss+xml;q=0.9,*/*;q=0.8',
        'Accept-Language' => 'en-US,en;q=0.8,*;q=0.5',
        'Accept-Encoding' => 'gzip, deflate',
    ];

    private int $maxRedirects;

    private int $maxBytes;

    private int $connectTimeout;

    private int $timeout;

    /** @var int<0, max> */
    private int $concurrency;

    private string $userAgent;

    /** @var list<int> */
    private array $allowedPorts;

    /**
     * @param  array<array-key, mixed>  $config  the `security` config array
     */
    public function __construct(
        private SsrfGuard $guard,
        private CharsetDecoder $decoder,
        array $config,
        private CookieJarFactory $cookies = new CookieJarFactory,
        private UrlResolver $resolver = new UrlResolver,
        private ?UrlPolicy $policy = null,
    ) {
        $this->maxRedirects = self::int($config, 'max_redirects', 5);
        $this->maxBytes = self::int($config, 'max_bytes', 5 * 1024 * 1024);
        $this->connectTimeout = self::int($config, 'connect_timeout', 5);
        $this->timeout = self::int($config, 'timeout', 20);
        $this->concurrency = self::int($config, 'concurrency', 6);
        $this->userAgent = is_string($config['user_agent'] ?? null) ? $config['user_agent'] : 'Mozilla/5.0 (compatible; FullTextRSS/4.0)';

        $ports = $config['allowed_ports'] ?? [80, 443];
        $this->allowedPorts = is_array($ports) ? array_values(array_filter($ports, is_int(...))) : [80, 443];
    }

    public function fetch(Url $url, FetchOptions $options = new FetchOptions): FetchedPage|FetchFailure
    {
        return $this->follow($url, $url, $options, $this->cookies->create(), 0);
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, Url>  $urls
     * @return array<TKey, FetchedPage|FetchFailure>
     */
    public function fetchMany(array $urls, FetchOptions $options = new FetchOptions): array
    {
        $results = [];
        $pending = [];

        foreach ($urls as $key => $url) {
            $failure = $this->check($url, $options);

            if ($failure instanceof FetchFailure) {
                $results[$key] = $failure;

                continue;
            }

            $pending[] = new PendingFetch(
                $key,
                $url,
                $this->cookies->create(),
                new ResponseLimiter($this->maxBytes),
            );
        }

        $responses = $pending === [] ? [] : Http::pool(function (Pool $pool) use ($pending, $options): array {
            $requests = [];

            foreach ($pending as $index => $item) {
                $requests[] = $this->configure($pool->as('item'.$index), $item->url, $options, $item->jar, $item->limiter)
                    ->get((string) $item->url);
            }

            return $requests;
        }, $this->concurrency);

        foreach ($pending as $index => $item) {
            $outcome = $this->interpret(
                $item->url,
                $item->url,
                $responses['item'.$index] ?? new FetchFailure('network', 'No response'),
                $options,
                $item->limiter,
            );

            $results[$item->key] = $outcome instanceof Url
                ? $this->redirect($item->url, $outcome, $options, $item->jar, 0)
                : $outcome;
        }

        $ordered = [];

        foreach (array_keys($urls) as $key) {
            $ordered[$key] = $results[$key];
        }

        return $ordered;
    }

    private function follow(Url $requested, Url $current, FetchOptions $options, CookieJar $jar, int $redirects): FetchedPage|FetchFailure
    {
        $failure = $this->check($current, $options);

        if ($failure instanceof FetchFailure) {
            return $failure;
        }

        $limiter = new ResponseLimiter($this->maxBytes);

        try {
            $response = $this->configure(Http::createPendingRequest(), $current, $options, $jar, $limiter)
                ->get((string) $current);
        } catch (Throwable $exception) {
            $response = $exception;
        }

        $outcome = $this->interpret($requested, $current, $response, $options, $limiter);

        return $outcome instanceof Url
            ? $this->redirect($requested, $outcome, $options, $jar, $redirects)
            : $outcome;
    }

    private function redirect(Url $requested, Url $next, FetchOptions $options, CookieJar $jar, int $redirects): FetchedPage|FetchFailure
    {
        if ($redirects + 1 > $this->maxRedirects) {
            return new FetchFailure('too_many_redirects', sprintf('More than %d redirects', $this->maxRedirects));
        }

        return $this->follow($requested, $next, $options, $jar, $redirects + 1);
    }

    /**
     * Policy checks that must pass before a socket is opened.
     */
    private function check(Url $url, FetchOptions $options): ?FetchFailure
    {
        if ($options->enforcePolicy && $this->policy instanceof UrlPolicy) {
            try {
                $this->policy->assertAllowed($url);
            } catch (BlockedUrl $exception) {
                return new FetchFailure('blocked', $exception->getMessage());
            }
        }

        if (! in_array($this->port($url), $this->allowedPorts, true)) {
            return new FetchFailure('blocked', sprintf('Port %d is not allowed', $this->port($url)));
        }

        try {
            $this->guard->assertAllowed($url);
        } catch (BlockedUrl $exception) {
            return new FetchFailure('blocked', $exception->getMessage());
        }

        return null;
    }

    private function configure(PendingRequest $request, Url $url, FetchOptions $options, CookieJar $jar, ResponseLimiter $limiter): PendingRequest
    {
        $guzzleOptions = [
            'allow_redirects' => false,
            'decode_content' => false,
            'cookies' => $jar,
            'on_headers' => $limiter->onHeaders(...),
            'progress' => $limiter->onProgress(...),
        ];

        $pin = $this->pin($url);

        if ($pin !== null) {
            $guzzleOptions['curl'] = [CURLOPT_RESOLVE => [$pin]];
        }

        if ($options->proxy !== null) {
            $guzzleOptions['proxy'] = $options->proxy;
        }

        return $request
            ->withOptions($guzzleOptions)
            ->withHeaders([...self::DEFAULT_HEADERS, ...$options->headers])
            ->withUserAgent($options->userAgent ?? $this->userAgent)
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout);
    }

    /**
     * `host:port:address` for CURLOPT_RESOLVE, so curl connects to the address
     * the guard validated instead of asking DNS again.
     */
    private function pin(Url $url): ?string
    {
        if (filter_var($url->host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $address = $this->guard->resolvedAddress($url->host);

        if ($address === null) {
            return null;
        }

        if (str_contains($address, ':')) {
            $address = '['.$address.']';
        }

        return sprintf('%s:%d:%s', $url->host, $this->port($url), $address);
    }

    private function interpret(Url $requested, Url $current, mixed $response, FetchOptions $options, ResponseLimiter $limiter): FetchedPage|FetchFailure|Url
    {
        if ($response instanceof FetchFailure) {
            return $response;
        }

        if (! $response instanceof Response) {
            return $this->failureFromException($response, $limiter);
        }

        $status = $response->status();
        $location = $response->header('Location');

        if ($status >= 300 && $status < 400 && $location !== '' && $options->followRedirects) {
            return $this->resolver->resolve($current, $location)
                ?? new FetchFailure('invalid_url', 'Unusable redirect target', $status);
        }

        if ($status >= 300) {
            return new FetchFailure('http_error', sprintf('HTTP %d', $status), $status);
        }

        $body = $this->decodeBody($response->body(), $response->header('Content-Encoding'));

        if ($body instanceof FetchFailure) {
            return $body;
        }

        if ($limiter->declaredTooLarge($response->header('Content-Length')) || $limiter->bodyTooLarge($body)) {
            return new FetchFailure('too_large', sprintf('Response exceeds %d bytes', $this->maxBytes), $status);
        }

        /** @var array<string, list<string>> $headers */
        $headers = array_change_key_case($response->headers(), CASE_LOWER);

        $refresh = $this->metaRefreshTarget($current, $body, $response->header('Content-Type'), $options);

        if ($refresh instanceof Url) {
            return $refresh;
        }

        return new FetchedPage(
            requestedUrl: $requested,
            effectiveUrl: $current,
            status: $status,
            headers: $headers,
            body: $options->raw ? $body : $this->decoder->toUtf8($body, $headers),
            contentType: $response->header('Content-Type'),
        );
    }

    /**
     * A small HTML page that only refreshes to another URL is a redirect: it
     * goes through the same guard and redirect limit as a Location header.
     */
    private function metaRefreshTarget(Url $current, string $body, string $contentType, FetchOptions $options): ?Url
    {
        if ($options->raw || ! $options->followRedirects) {
            return null;
        }

        $type = mb_strtolower($contentType);

        if ($type !== '' && ! str_contains($type, 'html')) {
            return null;
        }

        $target = MetaRefresh::target($body);

        return $target === null ? null : $this->resolver->resolve($current, $target);
    }

    /**
     * Inflates gzip/deflate bodies in small steps so a decompression bomb is
     * stopped at `max_bytes` of output instead of being expanded in full.
     */
    private function decodeBody(string $body, string $contentEncoding): string|FetchFailure
    {
        $encoding = mb_strtolower(trim($contentEncoding));

        $mode = match ($encoding) {
            '', 'identity' => null,
            'gzip', 'x-gzip' => ZLIB_ENCODING_GZIP,
            'deflate' => str_starts_with($body, "\x78") ? ZLIB_ENCODING_DEFLATE : ZLIB_ENCODING_RAW,
            default => false,
        };

        if ($mode === null) {
            return $body;
        }

        if ($mode === false) {
            return new FetchFailure('decode_error', sprintf('Unsupported content encoding "%s"', mb_substr($encoding, 0, 40)));
        }

        $context = inflate_init($mode);

        if ($context === false) {
            return new FetchFailure('decode_error', 'Cannot inflate the response');
        }

        $decoded = '';

        foreach (str_split($body, self::INFLATE_CHUNK) as $chunk) {
            $piece = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);

            if ($piece === false) {
                return new FetchFailure('decode_error', 'Corrupt '.$encoding.' response');
            }

            $decoded .= $piece;

            if (strlen($decoded) > $this->maxBytes) {
                return new FetchFailure('too_large', sprintf('Decompressed response exceeds %d bytes', $this->maxBytes));
            }
        }

        return $decoded;
    }

    private function failureFromException(mixed $error, ResponseLimiter $limiter): FetchFailure
    {
        if ($limiter->exceeded) {
            return new FetchFailure('too_large', sprintf('Response exceeds %d bytes', $this->maxBytes));
        }

        $message = $error instanceof Throwable ? $error->getMessage() : 'Unknown transport error';

        if (preg_match('/cURL error 28|timed out|timeout/i', $message) === 1) {
            return new FetchFailure('timeout', $message);
        }

        return new FetchFailure('network', $message);
    }

    private function port(Url $url): int
    {
        return $url->port ?? ($url->scheme === 'https' ? 443 : 80);
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @param  int<0, max>  $default
     * @return int<0, max>
     */
    private static function int(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? null;

        return is_int($value) && $value >= 0 ? $value : $default;
    }
}
