<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    protected function adminUrl(string $path = '/'): string
    {
        return 'http://'.config('platform.admin_subdomain').'.'.config('platform.domain').'/'.ltrim($path, '/');
    }
}
