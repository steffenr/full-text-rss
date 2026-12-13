<?php

declare(strict_types=1);

namespace App\Infrastructure\Patterns;

use RuntimeException;

/**
 * The upstream pattern archive could not be downloaded or is unsafe to use.
 */
final class PatternImportError extends RuntimeException {}
