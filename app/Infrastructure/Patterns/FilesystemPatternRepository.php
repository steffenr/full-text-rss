<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

use App\Domain\SitePattern\HostMatcher;
use App\Domain\SitePattern\PatternInfo;
use App\Domain\SitePattern\PatternParseError;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\SitePattern\SitePattern;
use App\Domain\Url\Url;
use DateTimeImmutable;

/**
 * Pattern files named `<host>.txt` in a standard (imported) and a custom
 * (local) directory. Custom always wins; only custom files are written.
 */
final class FilesystemPatternRepository implements PatternRepository
{
    private const int FINGERPRINT_WINDOW = 8192;

    private const string GLOBAL = 'global';

    private const string SAFE_NAME = '/^(?:\*\.|\.)?[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?(?:\.[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?)*$/';

    /** @var array<string, SitePattern|null> */
    private array $loaded = [];

    /**
     * @param  array<string, string>  $fingerprints  HTML snippet => pattern host
     */
    public function __construct(
        private readonly string $standardPath,
        private readonly string $customPath,
        private readonly array $fingerprints = [],
        private readonly PatternFileParser $parser = new PatternFileParser,
        private readonly PatternValidator $validator = new PatternValidator,
        private readonly HostMatcher $matcher = new HostMatcher,
    ) {}

    public function resolve(Url $url, string $html = ''): SitePattern
    {
        $pattern = null;

        foreach ($this->matcher->candidates($url->host) as $name) {
            $found = $this->load($name);

            if ($found instanceof SitePattern) {
                $pattern = $pattern instanceof SitePattern ? $pattern->merge($found) : $found;
            }
        }

        $pattern ??= $this->fingerprint($html);
        $pattern ??= SitePattern::empty();

        if ($pattern->allowsAutodetect()) {
            $global = $this->load(self::GLOBAL);

            if ($global instanceof SitePattern) {
                $pattern = $pattern->merge($global);
            }
        }

        return $pattern;
    }

    public function find(string $host): ?SitePattern
    {
        $name = $this->safeName($host);

        return $name === null ? null : $this->load($name);
    }

    public function all(): iterable
    {
        $names = [];

        foreach ([$this->customPath, $this->standardPath] as $directory) {
            foreach (glob($directory.'/*.txt') ?: [] as $file) {
                $name = basename($file, '.txt');

                if ($this->safeName($name) === $name) {
                    $names[$name] = true;
                }
            }
        }

        $names = array_keys($names);
        sort($names);

        foreach ($names as $name) {
            $pattern = $this->load($name);

            if ($pattern instanceof SitePattern) {
                yield $name => $pattern;
            }
        }
    }

    public function save(string $host, string $content): void
    {
        $name = $this->safeName($host) ?? throw PatternParseError::unsafeHost($host);
        $errors = $this->validator->validate($content);

        if ($errors !== []) {
            throw PatternParseError::invalid($name, $errors);
        }

        if (! is_dir($this->customPath)) {
            mkdir($this->customPath, 0775, true);
        }

        file_put_contents($this->path($this->customPath, $name), $content, LOCK_EX);
        unset($this->loaded[$name]);
    }

    public function delete(string $host): void
    {
        $name = $this->safeName($host) ?? throw PatternParseError::unsafeHost($host);
        $file = $this->path($this->customPath, $name);

        if (is_file($file)) {
            unlink($file);
        }

        unset($this->loaded[$name]);
    }

    public function sourceOf(string $host): ?string
    {
        $name = $this->safeName($host);

        if ($name === null) {
            return null;
        }

        return $this->read($this->path($this->customPath, $name))
            ?? $this->read($this->path($this->standardPath, $name));
    }

    public function describe(string $host): ?PatternInfo
    {
        $name = $this->safeName($host);

        if ($name === null) {
            return null;
        }

        $custom = $this->path($this->customPath, $name);
        $standard = $this->path($this->standardPath, $name);
        $times = array_filter([is_file($custom) ? filemtime($custom) : false, is_file($standard) ? filemtime($standard) : false], is_int(...));

        if (! is_file($custom) && ! is_file($standard)) {
            return null;
        }

        return new PatternInfo(
            host: $name,
            custom: is_file($custom),
            standard: is_file($standard),
            modified: $times === [] ? null : new DateTimeImmutable('@'.max($times)),
        );
    }

    private function fingerprint(string $html): ?SitePattern
    {
        if ($html === '') {
            return null;
        }

        $head = substr($html, 0, self::FINGERPRINT_WINDOW);

        foreach ($this->fingerprints as $needle => $host) {
            if ($needle === '' || ! str_contains($head, $needle)) {
                continue;
            }

            $pattern = $this->find($host);

            if ($pattern instanceof SitePattern) {
                return $pattern;
            }
        }

        return null;
    }

    /**
     * Custom merged over standard for one file name; null when neither exists.
     */
    private function load(string $name): ?SitePattern
    {
        if (array_key_exists($name, $this->loaded)) {
            return $this->loaded[$name];
        }

        $pattern = null;

        foreach ([$this->customPath, $this->standardPath] as $directory) {
            $content = $this->read($this->path($directory, $name));

            if ($content === null) {
                continue;
            }

            $parsed = $this->parser->parse($content);
            $pattern = $pattern instanceof SitePattern ? $pattern->merge($parsed) : $parsed;
        }

        return $this->loaded[$name] = $pattern;
    }

    private function read(string $file): ?string
    {
        if (! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $content = file_get_contents($file);

        return $content === false ? null : $content;
    }

    private function path(string $directory, string $name): string
    {
        return rtrim($directory, '/').'/'.$name.'.txt';
    }

    private function safeName(string $host): ?string
    {
        $name = $this->matcher->normalise($host);

        return preg_match(self::SAFE_NAME, $name) === 1 ? $name : null;
    }
}
