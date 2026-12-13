<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'php' => PHP_VERSION,
            'cache' => config('cache.default'),
            'patterns' => $this->patternDirectoryIsWritable(),
        ]);
    }

    private function patternDirectoryIsWritable(): bool
    {
        $path = config('site-patterns.custom_path');

        if (! is_string($path)) {
            return false;
        }

        return is_dir($path) && is_writable($path);
    }
}
