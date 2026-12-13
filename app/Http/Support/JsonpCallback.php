<?php

declare(strict_types=1);

namespace App\Http\Support;

/**
 * JSONP callback names: dotted JavaScript identifiers only, so the wrapper
 * can never inject script.
 */
final class JsonpCallback
{
    private const string PATTERN = '/^[A-Za-z_$][A-Za-z0-9_$]*(?:\.[A-Za-z_$][A-Za-z0-9_$]*)*$/';

    private const int MAX_LENGTH = 128;

    public static function isValid(string $callback): bool
    {
        return strlen($callback) <= self::MAX_LENGTH && preg_match(self::PATTERN, $callback) === 1;
    }

    public static function wrap(string $callback, string $json): string
    {
        return $callback.'('.$json.');';
    }
}
