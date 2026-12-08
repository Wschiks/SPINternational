<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The reel assist is random; tests that need it turn it on themselves.
        config(['spin.assist.general' => 0]);
    }
}
