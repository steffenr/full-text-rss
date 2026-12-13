<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use App\Domain\SitePattern\PatternInfo;
use App\Domain\SitePattern\PatternRepository;
use App\Domain\SitePattern\SitePattern;

final readonly class ListPatterns
{
    public function __construct(private PatternRepository $patterns) {}

    /**
     * @return list<array{info: PatternInfo, directives: int}>
     */
    public function handle(?string $query = null): array
    {
        $needle = mb_strtolower(trim((string) $query));
        $rows = [];

        foreach ($this->patterns->all() as $host => $pattern) {
            if ($needle !== '' && ! str_contains($host, $needle)) {
                continue;
            }

            $info = $this->patterns->describe($host);

            if ($info instanceof PatternInfo) {
                $rows[] = ['info' => $info, 'directives' => count(self::directivesUsed($pattern))];
            }
        }

        return $rows;
    }

    /**
     * Directive names that carry a value in the pattern, in file order.
     *
     * @return list<string>
     */
    public static function directivesUsed(SitePattern $pattern): array
    {
        $used = [];

        foreach (get_object_vars($pattern) as $property => $value) {
            if ($value !== null && $value !== []) {
                $used[] = strtolower((string) preg_replace('/[A-Z]/', '_$0', $property));
            }
        }

        return $used;
    }
}
