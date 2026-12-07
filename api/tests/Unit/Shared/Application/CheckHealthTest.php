<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Application;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Src\Shared\Application\DTOs\HealthReport;
use Src\Shared\Application\DTOs\QueueSnapshot;
use Src\Shared\Application\UseCases\CheckHealth;
use Tests\Support\Shared\FakeDatabaseStatusChecker;
use Tests\Support\Shared\FakeQueueMonitor;

final class CheckHealthTest extends TestCase
{
    /** The report is healthy when the database answers and the queue is up to date, at the given moment. */
    public function test_reports_healthy_when_the_database_answers_and_the_queue_is_up_to_date(): void
    {
        $now = new DateTimeImmutable('2026-10-12T14:00:00-06:00');

        $report = $this->check(true, new QueueSnapshot(pending: 3, failed: 0, oldestPendingSeconds: 20), $now);

        $this->assertTrue($report->isHealthy());
        $this->assertTrue($report->databaseAvailable);
        $this->assertSame('ok', $report->queueStatus());
        $this->assertSame($now, $report->checkedAt);
    }

    /** The report is degraded when the database does not answer, and the queue is not even asked. */
    public function test_reports_degraded_when_the_database_does_not_answer(): void
    {
        $report = $this->check(false, new QueueSnapshot(pending: 0, failed: 0, oldestPendingSeconds: 0));

        $this->assertFalse($report->isHealthy());
        $this->assertFalse($report->databaseAvailable);
        $this->assertSame('unavailable', $report->queueStatus());
    }

    /** The report is degraded when the oldest job has waited more than five minutes: the worker is behind. */
    public function test_reports_degraded_when_the_queue_is_delayed(): void
    {
        $report = $this->check(true, new QueueSnapshot(pending: 8, failed: 0, oldestPendingSeconds: 301));

        $this->assertFalse($report->isHealthy());
        $this->assertSame('delayed', $report->queueStatus());
    }

    /** Exactly five minutes of waiting is still on time. */
    public function test_five_minutes_of_waiting_is_still_on_time(): void
    {
        $report = $this->check(true, new QueueSnapshot(pending: 1, failed: 0, oldestPendingSeconds: 300));

        $this->assertTrue($report->isHealthy());
        $this->assertSame('ok', $report->queueStatus());
    }

    /** Failed jobs are listed in the panel but they do not degrade the health by themselves. */
    public function test_failed_jobs_alone_do_not_degrade_the_report(): void
    {
        $report = $this->check(true, new QueueSnapshot(pending: 0, failed: 4, oldestPendingSeconds: 0));

        $this->assertTrue($report->isHealthy());
    }

    /** The report is degraded when the queue cannot be read. */
    public function test_reports_degraded_when_the_queue_cannot_be_read(): void
    {
        $report = $this->check(true, null);

        $this->assertFalse($report->isHealthy());
        $this->assertSame('unavailable', $report->queueStatus());
    }

    /** Run the check with the given answers of the database and the queue. */
    private function check(bool $database, ?QueueSnapshot $queue, ?DateTimeImmutable $now = null): HealthReport
    {
        return new CheckHealth(new FakeDatabaseStatusChecker($database), new FakeQueueMonitor($queue))
            ->execute($now ?? new DateTimeImmutable);
    }
}
