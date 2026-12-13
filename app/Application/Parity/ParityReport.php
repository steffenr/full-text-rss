<?php

declare(strict_types=1);

namespace App\Application\Parity;

final readonly class ParityReport
{
    /**
     * @param  list<string>  $missingTokens
     * @param  array<string, array{expected: string, actual: ?string}>  $metadataMismatches
     * @param  list<string>  $boilerplateViolations
     */
    public function __construct(
        public bool $passed,
        public float $recall,
        public array $missingTokens,
        public array $metadataMismatches,
        public array $boilerplateViolations,
        public bool $emptyBody = false,
        public float $minRecall = ParityExpectation::DEFAULT_MIN_RECALL,
    ) {}

    public function summary(int $maxMissing = 25): string
    {
        $lines = [sprintf('%s: recall %s (min %s)', $this->passed ? 'PASS' : 'FAIL', $this->recall, $this->minRecall)];

        if ($this->emptyBody) {
            $lines[] = 'empty body';
        }

        if ($this->missingTokens !== []) {
            $lines[] = 'missing: '.implode(' ', array_slice($this->missingTokens, 0, $maxMissing))
                .(count($this->missingTokens) > $maxMissing ? sprintf(' … (+%d)', count($this->missingTokens) - $maxMissing) : '');
        }

        foreach ($this->metadataMismatches as $field => $mismatch) {
            $lines[] = sprintf('%s: expected "%s", got "%s"', $field, $mismatch['expected'], $mismatch['actual'] ?? '');
        }

        foreach ($this->boilerplateViolations as $marker) {
            $lines[] = sprintf('boilerplate present: "%s"', $marker);
        }

        return implode("\n", $lines);
    }
}
