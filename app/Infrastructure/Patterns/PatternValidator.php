<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

use App\Domain\Extraction\ParserName;
use App\Domain\SitePattern\Directive;
use App\Infrastructure\Html\XPathEngine;

/**
 * Explains what the tolerant parser would silently skip, one message per
 * problem, each prefixed with its line number.
 */
final readonly class PatternValidator
{
    public function __construct(private XPathEngine $xpath = new XPathEngine) {}

    /**
     * @return list<string>
     */
    public function validate(string $content): array
    {
        if (! mb_check_encoding($content, 'UTF-8')) {
            return ['File is not valid UTF-8'];
        }

        $errors = [];

        foreach (PatternFileParser::tokenize($content) as $token) {
            $prefix = sprintf('Line %d: ', $token['line']);

            if (isset($token['error'])) {
                $errors[] = $prefix.$token['error'];

                continue;
            }

            $error = $this->check($token['directive'], $token['argument'], $token['value']);

            if ($error !== null) {
                $errors[] = $prefix.$error;
            }
        }

        return $errors;
    }

    private function check(string $name, ?string $argument, string $value): ?string
    {
        $directive = Directive::tryFrom($name);

        if ($directive === null) {
            return sprintf('unknown directive "%s"', $name);
        }

        if ($argument !== null && $directive !== Directive::ReplaceString && $directive !== Directive::HttpHeader) {
            return sprintf('"%s" does not take an argument', $name);
        }

        if ($value === '' && $directive !== Directive::ReplaceString) {
            return sprintf('"%s" needs a value', $name);
        }

        return match (true) {
            $directive->isBoolean() && Directive::booleanValue($value) === null => sprintf('"%s" must be yes or no', $name),
            $directive === Directive::Parser && ParserName::fromLegacy($value) === null => sprintf('unknown parser "%s"', $value),
            $directive === Directive::HttpHeader && $argument === null && ! str_contains($value, ':') => 'http_header needs "Name: value"',
            $directive->isXPath() && ! $this->xpath->compile($value) => sprintf('invalid XPath "%s"', $value),
            default => null,
        };
    }
}
