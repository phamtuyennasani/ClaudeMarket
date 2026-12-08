<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test trang web không phụ thuộc việc đã chạy `npm run build` hay chưa.
        $this->withoutVite();
    }
}
