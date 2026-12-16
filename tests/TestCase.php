<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Redis;
use Tests\Support\FakeRedis;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Redis::shouldReceive('connection')->with('camera')->andReturn(new FakeRedis);
    }
}
