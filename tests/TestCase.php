<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Continue the test with an authenticated admin session.
     */
    public function actingAsAdmin(): static
    {
        return $this->withSession([(string) config('admin.session_key') => true]);
    }
}
