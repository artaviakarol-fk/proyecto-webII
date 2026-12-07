<?php

declare(strict_types=1);

namespace Tests\Feature\Shared;

use Src\Shared\Application\Contracts\QueueMonitor;
use Src\Shared\Application\DTOs\QueueSnapshot;
use Src\Shared\Domain\Contracts\DatabaseStatusChecker;
use Tests\Support\RefreshDatabaseAsOwner;
use Tests\Support\Shared\FakeQueueMonitor;
use Tests\TestCase;

final class HealthCheckTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    /** The framework health route reports the application as up. */
    public function test_framework_health_route_reports_the_application_as_up(): void
    {
        $this->get('/up')->assertOk();
    }

    /** The API health route reports the application, its database and its queue. */
    public function test_health_route_reports_the_application_the_database_and_the_queue(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.app', 'ok')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.queue', 'ok')
            ->assertJsonStructure(['status', 'checks' => ['app', 'database', 'queue'], 'checked_at']);
    }

    /** An unavailable database degrades the report but still answers 200. */
    public function test_unavailable_database_degrades_the_report(): void
    {
        $this->app->instance(DatabaseStatusChecker::class, new class implements DatabaseStatusChecker
        {
            public function isAvailable(): bool
            {
                return false;
            }
        });

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.app', 'ok')
            ->assertJsonPath('checks.database', 'unavailable');
    }

    /** A queue whose oldest job has waited too long degrades the report: the worker is behind. */
    public function test_a_delayed_queue_degrades_the_report(): void
    {
        $this->app->instance(QueueMonitor::class, new FakeQueueMonitor(new QueueSnapshot(pending: 5, failed: 0, oldestPendingSeconds: 900)));

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.queue', 'delayed');
    }

    /** A queue that cannot be read degrades the report. */
    public function test_a_queue_that_cannot_be_read_degrades_the_report(): void
    {
        $this->app->instance(QueueMonitor::class, new FakeQueueMonitor(null));

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.queue', 'unavailable');
    }

    /** The public health route never shows the counts of the queue or the errors: those are for the panel. */
    public function test_the_public_route_does_not_leak_the_queue_details(): void
    {
        $this->getJson('/api/v1/health')
            ->assertJsonMissingPath('cola')
            ->assertJsonMissingPath('errores_recientes')
            ->assertJsonMissingPath('checks.pendientes');
    }
}
