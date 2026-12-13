<?php

declare(strict_types=1);

namespace App\Http\Support;

final readonly class KeyCheck
{
    /**
     * @param  string|null  $index  the key's index, safe to show in URLs
     * @param  string|null  $hash  sha1(key . url), safe to show in URLs
     * @param  bool  $plaintext  the caller sent the key itself
     */
    public function __construct(
        public bool $valid,
        public ?string $index,
        public ?string $hash,
        public bool $plaintext,
    ) {}

    public static function none(): self
    {
        return new self(false, null, null, false);
    }
}
