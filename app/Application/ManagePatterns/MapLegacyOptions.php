<?php

declare(strict_types=1);

namespace App\Application\ManagePatterns;

/**
 * Translates legacy `$options` values into `.env` entries and
 * `config/fulltext.php` overrides according to config/legacy-map.php.
 */
final readonly class MapLegacyOptions
{
    /** @var array<string, array{type: string, env?: string, config?: string}> */
    private array $map;

    /**
     * @param  array<string, array{type: string, env?: string, config?: string}>|null  $map  defaults to config/legacy-map.php
     */
    public function __construct(?array $map = null)
    {
        $this->map = $map ?? self::defaultMap();
    }

    /**
     * @param  array<string, mixed>  $assignments  legacy option name => value
     * @return array{env: array<string, string>, config: array<string, mixed>, unmapped: list<string>}
     */
    public function map(array $assignments): array
    {
        $env = [];
        $config = [];
        $unmapped = [];

        foreach ($assignments as $name => $value) {
            $rule = $this->map[$name] ?? null;

            if ($rule === null) {
                $unmapped[] = $name;

                continue;
            }

            $converted = $this->convert($rule, $value);

            if (is_string($converted)) {
                $unmapped[] = sprintf('%s (%s)', $name, $converted);

                continue;
            }

            $env = [...$env, ...$converted['env']];

            if (isset($rule['config'])) {
                $config = $this->set($config, explode('.', $rule['config']), $converted['config']);
            }
        }

        sort($unmapped);

        return ['env' => $env, 'config' => $config, 'unmapped' => $unmapped];
    }

    /**
     * @return array<string, array{type: string, env?: string, config?: string}>
     */
    private static function defaultMap(): array
    {
        /** @var array<string, array{type: string, env?: string, config?: string}> $map */
        $map = require dirname(__DIR__, 3).'/config/legacy-map.php';

        return $map;
    }

    /**
     * @param  array{type: string, env?: string, config?: string}  $rule
     * @return array{config: mixed, env: array<string, string>}|string the converted value, or why it cannot be mapped
     */
    private function convert(array $rule, mixed $value): array|string
    {
        $converted = match ($rule['type']) {
            'bool' => is_bool($value) || $value === 0 || $value === 1
                ? [(bool) $value, $value ? 'true' : 'false']
                : 'expected true or false',
            'int' => is_int($value) || (is_string($value) && preg_match('/^\d+$/', $value) === 1)
                ? [(int) $value, (string) $value]
                : 'expected an integer',
            'minutes' => is_int($value) && $value >= 0
                ? [$value * 60, (string) ($value * 60)]
                : 'expected a number of minutes',
            'string' => is_string($value) || is_int($value) || is_float($value)
                ? [(string) $value, (string) $value]
                : 'expected text',
            'tristate' => $this->tristate($value),
            'mode' => is_bool($value) || is_int($value) || is_string($value)
                ? [$value, is_bool($value) ? ($value ? 'true' : 'false') : (string) $value]
                : 'expected true, false, a number or text',
            'list' => is_array($value) ? [array_values($value), null] : 'expected a list',
            'array' => is_array($value) ? [$value, null] : 'expected an array',
            'credentials' => $this->credentials($value),
            default => 'unsupported mapping type '.$rule['type'],
        };

        if (is_string($converted)) {
            return $converted;
        }

        [$config, $env] = $converted;

        return [
            'config' => $config,
            'env' => match (true) {
                is_array($env) => $env,
                is_string($env) && isset($rule['env']) => [$rule['env'] => $env],
                default => [],
            },
        ];
    }

    /**
     * @return array{bool|string, string}|string
     */
    private function tristate(mixed $value): array|string
    {
        if (is_bool($value)) {
            return [$value, $value ? 'true' : 'false'];
        }

        $value = is_string($value) ? strtolower($value) : null;

        return match ($value) {
            'user' => ['user', 'user'],
            'true', 'false' => [$value === 'true', $value],
            default => 'expected true, false or "user"',
        };
    }

    /**
     * @return array{null, array<string, string>}|string
     */
    private function credentials(mixed $value): array|string
    {
        if (! is_array($value) || ! is_string($value['username'] ?? null) || ! is_string($value['password'] ?? null) || $value['password'] === '') {
            return 'expected username and password';
        }

        return [null, [
            'FTR_ADMIN_USERNAME' => $value['username'],
            'FTR_ADMIN_PASSWORD_HASH' => password_hash($value['password'], PASSWORD_BCRYPT),
        ]];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $segments
     * @return array<string, mixed>
     */
    private function set(array $config, array $segments, mixed $value): array
    {
        $key = array_shift($segments);

        if ($key === null) {
            return $config;
        }

        if ($segments === []) {
            $config[$key] = $value;

            return $config;
        }

        $child = $config[$key] ?? [];
        /** @var array<string, mixed> $child */
        $child = is_array($child) ? $child : [];
        $config[$key] = $this->set($child, $segments, $value);

        return $config;
    }
}
