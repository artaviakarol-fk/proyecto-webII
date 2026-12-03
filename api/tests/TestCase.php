<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Src\Shared\Infrastructure\Broadcasting\MovimientoNegocio;

abstract class TestCase extends BaseTestCase
{
    /** No test reaches a real service: a request that is not faked fails the test, and Reverb is never called. */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // With the sync queue a broadcast would be sent at once to a Reverb that is not running; the tests of the
        // live board assert on this faked event instead.
        Event::fake([MovimientoNegocio::class]);
    }
}
