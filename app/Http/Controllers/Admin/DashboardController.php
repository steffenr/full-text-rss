<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Environment diagnostics: PHP runtime, extensions, writable paths and the
 * effective fulltext configuration with secrets masked.
 */
final class DashboardController extends Controller
{
    private const array EXTENSIONS = ['intl', 'mbstring', 'dom', 'libxml', 'curl', 'tidy', 'openssl'];

    private const array SECRET_KEYS = ['api_keys', 'password', 'password_hash', 'key', 'secret', 'token'];

    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'extensions' => array_combine(self::EXTENSIONS, array_map(extension_loaded(...), self::EXTENSIONS)),
            'paths' => $this->paths(),
            'config' => $this->mask(config()->array('fulltext')),
        ]);
    }

    /**
     * @return array<string, bool>
     */
    private function paths(): array
    {
        $paths = [
            config()->string('site-patterns.custom_path'),
            config()->string('site-patterns.standard_path'),
            storage_path('framework/cache'),
            storage_path('logs'),
        ];

        return array_combine($paths, array_map(is_writable(...), $paths));
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return array<string, string>
     */
    private function mask(array $config, string $prefix = ''): array
    {
        $flat = [];

        foreach ($config as $key => $value) {
            $name = $prefix.$key;

            if (in_array((string) $key, self::SECRET_KEYS, true)) {
                $flat[$name] = $value === [] || $value === null || $value === '' ? '(none)' : '***';
            } elseif (is_array($value) && ! array_is_list($value)) {
                $flat += $this->mask($value, $name.'.');
            } else {
                $flat[$name] = match (true) {
                    is_bool($value) => $value ? 'true' : 'false',
                    $value === null => 'null',
                    is_array($value) => $value === [] ? '[]' : implode(', ', array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '…', $value)),
                    is_scalar($value) => (string) $value,
                    default => '…',
                };
            }
        }

        return $flat;
    }
}
