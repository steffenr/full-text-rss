<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

use PhpToken;

/**
 * Reads `$options->name = <literal>;` assignments from a legacy
 * custom_config.php with the PHP tokenizer. The file is never included or
 * evaluated: anything other than literal scalars, arrays and comments is
 * rejected with its line number.
 */
final class LegacyConfigParser
{
    private const array IGNORED = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG];

    /** @var list<PhpToken> */
    private array $tokens = [];

    private int $position = 0;

    /**
     * @return array<string, mixed> option name => value, later assignments winning
     *
     * @throws LegacyConfigError
     */
    public function parse(string $source): array
    {
        $this->tokens = [];
        $this->position = 0;

        foreach (PhpToken::tokenize($source) as $token) {
            if ($token->is(T_INLINE_HTML) && trim($token->text) !== '') {
                throw LegacyConfigError::at($token->line, 'Text outside PHP tags.');
            }

            if (! $token->is(self::IGNORED) && ! $token->is(T_INLINE_HTML)) {
                $this->tokens[] = $token;
            }
        }

        $options = [];

        while ($this->position < count($this->tokens)) {
            $this->expect(fn (PhpToken $token): bool => $token->is(T_VARIABLE) && $token->text === '$options', 'Expected `$options->…`.');
            $this->expect(fn (PhpToken $token): bool => $token->is(T_OBJECT_OPERATOR), 'Expected `->` after `$options`.');
            $name = $this->expect(fn (PhpToken $token): bool => $token->is(T_STRING), 'Expected an option name.')->text;
            $this->expect(fn (PhpToken $token): bool => $token->text === '=', 'Expected `=`.');
            $options[$name] = $this->value();
            $this->expect(fn (PhpToken $token): bool => $token->text === ';', 'Expected `;` after the value.');
        }

        return $options;
    }

    private function value(): mixed
    {
        $token = $this->current();

        if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            $this->position++;

            return $this->string($token->text);
        }

        if ($token->is([T_LNUMBER, T_DNUMBER])) {
            $this->position++;

            return $this->number($token);
        }

        if ($token->text === '-') {
            $this->position++;
            $number = $this->expect(fn (PhpToken $next): bool => $next->is([T_LNUMBER, T_DNUMBER]), 'Expected a number after `-`.');

            return -$this->number($number);
        }

        if ($token->is(T_STRING)) {
            $this->position++;

            return match (strtolower($token->text)) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => throw LegacyConfigError::at($token->line, sprintf('Constant `%s` is not a literal.', $token->text)),
            };
        }

        if ($token->is(T_ARRAY)) {
            $this->position++;
            $this->expect(fn (PhpToken $next): bool => $next->text === '(', 'Expected `(` after `array`.');

            return $this->elements(')');
        }

        if ($token->text === '[') {
            $this->position++;

            return $this->elements(']');
        }

        throw LegacyConfigError::at($token->line, sprintf('`%s` is not a literal value.', mb_strimwidth($token->text, 0, 40, '…')));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function elements(string $close): array
    {
        $items = [];

        while ($this->current()->text !== $close) {
            $first = $this->value();

            if ($this->current()->is(T_DOUBLE_ARROW)) {
                $line = $this->current()->line;
                $this->position++;

                if (! is_int($first) && ! is_string($first)) {
                    throw LegacyConfigError::at($line, 'Array keys must be strings or integers.');
                }

                $items[$first] = $this->value();
            } else {
                $items[] = $first;
            }

            if ($this->current()->text === ',') {
                $this->position++;
            } elseif ($this->current()->text !== $close) {
                throw LegacyConfigError::at($this->current()->line, sprintf('Expected `,` or `%s`.', $close));
            }
        }

        $this->position++;

        return $items;
    }

    private function string(string $literal): string
    {
        $literal = ltrim($literal, 'bB');
        $inner = substr($literal, 1, -1);

        return $literal[0] === "'"
            ? strtr($inner, ['\\\\' => '\\', "\\'" => "'"])
            : stripcslashes($inner);
    }

    private function number(PhpToken $token): int|float
    {
        $text = str_replace('_', '', $token->text);

        return $token->is(T_DNUMBER) ? (float) $text : intval($text, 0);
    }

    /**
     * @param  callable(PhpToken): bool  $matches
     */
    private function expect(callable $matches, string $problem): PhpToken
    {
        $token = $this->current();

        if (! $matches($token)) {
            throw LegacyConfigError::at($token->line, $problem);
        }

        $this->position++;

        return $token;
    }

    private function current(): PhpToken
    {
        return $this->tokens[$this->position]
            ?? throw LegacyConfigError::at(($this->tokens[array_key_last($this->tokens) ?? 0] ?? null)->line ?? 1, 'Unexpected end of file.');
    }
}
