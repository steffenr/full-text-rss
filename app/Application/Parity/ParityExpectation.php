<?php

declare(strict_types=1);

namespace App\Application\Parity;

use InvalidArgumentException;
use JsonException;

/**
 * What the legacy oracle produced for one captured page, plus hand-labelled
 * boilerplate markers that must not survive extraction.
 */
final readonly class ParityExpectation
{
    public const float DEFAULT_MIN_RECALL = 0.85;

    /**
     * @param  list<string>  $boilerplateMarkers
     */
    public function __construct(
        public string $url,
        public ?string $title,
        public ?string $author,
        public ?string $date,
        public ?string $language,
        public string $expectedText,
        public array $boilerplateMarkers = [],
        public float $minRecall = self::DEFAULT_MIN_RECALL,
    ) {}

    public static function fromFile(string $path): self
    {
        try {
            $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException(sprintf('Invalid expectation file %s: %s', $path, $exception->getMessage()), 0, $exception);
        }

        if (! is_array($data) || ! is_string($data['url'] ?? null) || $data['url'] === '') {
            throw new InvalidArgumentException(sprintf('Expectation file %s has no url.', $path));
        }

        $markers = is_array($data['boilerplate_markers'] ?? null) ? $data['boilerplate_markers'] : [];

        return new self(
            url: $data['url'],
            title: self::optionalString($data, 'title'),
            author: self::optionalString($data, 'author'),
            date: self::optionalString($data, 'date'),
            language: self::optionalString($data, 'language'),
            expectedText: self::optionalString($data, 'expected_text') ?? '',
            boilerplateMarkers: array_values(array_filter($markers, is_string(...))),
            minRecall: is_numeric($data['min_recall'] ?? null) ? (float) $data['min_recall'] : self::DEFAULT_MIN_RECALL,
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function optionalString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
