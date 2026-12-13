<?php

declare(strict_types=1);

namespace App\Infrastructure\Cache;

use RuntimeException;

/**
 * A cached entry that no longer decodes; treated as a cache miss.
 *
 * @internal
 */
final class CorruptEntry extends RuntimeException {}
