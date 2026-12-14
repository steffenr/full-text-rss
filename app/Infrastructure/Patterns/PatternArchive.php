<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

use ZipArchive;

/**
 * Reads pattern files from an upstream zip without extracting it to disk.
 * Only `.txt` files at the archive root (or inside its single top folder)
 * are considered; any entry that tries to leave the archive rejects the
 * whole archive, as do oversized entries and totals.
 */
final readonly class PatternArchive
{
    private const string SAFE_NAME = '/^(?:\.)?[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?(?:\.[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?)+$/';

    public function __construct(
        private int $maxEntryBytes = 256 * 1024,
        private int $maxTotalBytes = 20 * 1024 * 1024,
        private int $maxEntries = 20_000,
    ) {}

    /**
     * @return array{files: array<string, string>, skipped: array<string, string>}
     *
     * @throws PatternImportError
     */
    public function read(string $path): array
    {
        $zip = new ZipArchive;

        if (! is_file($path) || $zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new PatternImportError('The download is not a readable zip archive.');
        }

        try {
            return $this->entries($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array{files: array<string, string>, skipped: array<string, string>}
     */
    private function entries(ZipArchive $zip): array
    {
        if ($zip->numFiles > $this->maxEntries) {
            throw new PatternImportError(sprintf('The archive has more than %d entries.', $this->maxEntries));
        }

        $files = [];
        $skipped = [];
        $total = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);

            if ($stat === false) {
                throw new PatternImportError('The archive is corrupt.');
            }

            $entry = $stat['name'];
            $this->assertContained($entry);

            if (str_ends_with($entry, '/')) {
                continue;
            }

            $basename = $this->rootLevelName($entry);

            if ($basename === null || ! str_ends_with(strtolower($basename), '.txt')) {
                continue;
            }

            $total += $stat['size'];

            if ($stat['size'] > $this->maxEntryBytes) {
                throw new PatternImportError(sprintf('%s is larger than %d KB.', $basename, intdiv($this->maxEntryBytes, 1024)));
            }

            if ($total > $this->maxTotalBytes) {
                throw new PatternImportError(sprintf('The archive unpacks to more than %d MB.', intdiv($this->maxTotalBytes, 1024 * 1024)));
            }

            $name = substr($basename, 0, -4);

            if (preg_match(self::SAFE_NAME, $name) !== 1) {
                $skipped[$basename] = 'not a host name';

                continue;
            }

            // Read exactly the declared size: PHP keeps the whole requested
            // buffer alive per returned string, so a generous cap here would
            // pin maxEntryBytes for every small file in the archive.
            $content = $zip->getFromIndex($index, $stat['size']);

            if ($content === false || strlen($content) > $this->maxEntryBytes) {
                throw new PatternImportError(sprintf('%s could not be read.', $basename));
            }

            if (! mb_check_encoding($content, 'UTF-8')) {
                $skipped[$basename] = 'not valid UTF-8';

                continue;
            }

            $files[$name] = $content;
        }

        ksort($files);
        ksort($skipped);

        return ['files' => $files, 'skipped' => $skipped];
    }

    private function assertContained(string $entry): void
    {
        $normalised = str_replace('\\', '/', $entry);

        if ($normalised !== $entry
            || str_starts_with($entry, '/')
            || str_contains($entry, "\0")
            || preg_match('#(^|/)\.\.(/|$)#', $entry) === 1
            || preg_match('#^[A-Za-z]:#', $entry) === 1) {
            throw new PatternImportError(sprintf('The archive contains an unsafe path: %s', mb_scrub($entry)));
        }
    }

    /**
     * The file name of an entry at the root or one folder deep; null deeper.
     */
    private function rootLevelName(string $entry): ?string
    {
        $parts = explode('/', $entry);

        return match (count($parts)) {
            1 => $parts[0],
            2 => $parts[1],
            default => null,
        };
    }
}
