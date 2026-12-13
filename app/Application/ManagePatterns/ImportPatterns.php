<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use App\Infrastructure\Patterns\PatternArchive;
use App\Infrastructure\Patterns\PatternDiff;
use App\Infrastructure\Patterns\PatternImportError;
use DateTimeImmutable;

/**
 * Mirrors an upstream pattern archive into the standard directory. Custom
 * patterns live elsewhere and are never touched.
 */
final readonly class ImportPatterns
{
    public const string VERSION_FILE = 'version.json';

    public function __construct(
        private string $standardPath,
        private PatternArchive $archive = new PatternArchive,
    ) {}

    /**
     * @throws PatternImportError
     */
    public function preview(string $zipPath): PatternDiff
    {
        $read = $this->archive->read($zipPath);
        $current = $this->current();
        $added = [];
        $changed = [];
        $unchanged = 0;

        foreach ($read['files'] as $name => $content) {
            if (! array_key_exists($name, $current)) {
                $added[] = $name;
            } elseif ($current[$name] !== $content) {
                $changed[] = $name;
            } else {
                $unchanged++;
            }
        }

        return new PatternDiff(
            added: $added,
            changed: $changed,
            removed: array_values(array_diff(array_keys($current), array_keys($read['files']))),
            skipped: $read['skipped'],
            manifestHash: (string) hash_file('sha256', $zipPath),
            unchanged: $unchanged,
            files: array_intersect_key($read['files'], array_flip([...$added, ...$changed])),
        );
    }

    /**
     * Writes added and changed files (temp file + rename each), deletes
     * removed ones and records the import. Returns the number of files touched.
     */
    public function apply(PatternDiff $diff, string $source = ''): int
    {
        if (! is_dir($this->standardPath) && ! mkdir($this->standardPath, 0775, true) && ! is_dir($this->standardPath)) {
            throw new PatternImportError('The standard pattern directory cannot be created.');
        }

        $touched = 0;

        foreach ($diff->files as $name => $content) {
            $this->write($this->standardPath.'/'.$name.'.txt', $content);
            $touched++;
        }

        foreach ($diff->removed as $name) {
            $file = $this->standardPath.'/'.$name.'.txt';

            if (is_file($file) && unlink($file)) {
                $touched++;
            }
        }

        $this->write($this->standardPath.'/'.self::VERSION_FILE, (string) json_encode([
            'hash' => $diff->manifestHash,
            'source' => $source,
            'imported_at' => new DateTimeImmutable()->format(DATE_ATOM),
            'added' => count($diff->added),
            'changed' => count($diff->changed),
            'removed' => count($diff->removed),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $touched;
    }

    /**
     * @return array{hash?: string, source?: string, imported_at?: string}|null
     */
    public function lastImport(): ?array
    {
        $file = $this->standardPath.'/'.self::VERSION_FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        if (! is_array($data)) {
            return null;
        }

        return array_filter(
            array_intersect_key($data, array_flip(['hash', 'source', 'imported_at'])),
            is_string(...),
        );
    }

    /**
     * @return array<string, string>
     */
    private function current(): array
    {
        $current = [];

        foreach (glob($this->standardPath.'/*.txt') ?: [] as $file) {
            $current[basename($file, '.txt')] = (string) file_get_contents($file);
        }

        ksort($current);

        return $current;
    }

    private function write(string $target, string $content): void
    {
        $temp = tempnam(dirname($target), '.import-');

        if ($temp === false || file_put_contents($temp, $content) === false) {
            throw new PatternImportError('Cannot write to the standard pattern directory.');
        }

        chmod($temp, 0664);

        if (! rename($temp, $target)) {
            @unlink($temp);

            throw new PatternImportError('Cannot replace '.basename($target).'.');
        }
    }
}
