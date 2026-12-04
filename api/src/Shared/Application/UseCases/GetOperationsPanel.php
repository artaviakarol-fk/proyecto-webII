<?php

declare(strict_types=1);

namespace Src\Shared\Application\UseCases;

use DateTimeImmutable;
use Src\Shared\Application\Contracts\QueueMonitor;
use Src\Shared\Application\DTOs\OperationsReport;

final readonly class GetOperationsPanel
{
    /** How many failed jobs the panel lists. */
    public const int FAILURES_SHOWN = 10;

    /** Receive the health check and the monitor of the queue. */
    public function __construct(
        private CheckHealth $health,
        private QueueMonitor $queue,
    ) {}

    /** Gather how the system is doing at the given moment. */
    public function execute(DateTimeImmutable $now): OperationsReport
    {
        return new OperationsReport(
            health: $this->health->execute($now),
            failures: $this->queue->recentFailures(self::FAILURES_SHOWN),
        );
    }
}
