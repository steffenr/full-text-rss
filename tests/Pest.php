<?php

declare(strict_types=1);

use Tests\TestCase;

pest()->extend(TestCase::class)->in(__DIR__);

/**
 * Contents of a file under tests/Fixtures/html (Pest's own fixture() returns a path).
 */
function htmlFixture(string $name): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/html/'.$name);
}
