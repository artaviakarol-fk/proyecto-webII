<?php

declare(strict_types=1);

namespace Src\Shared\Application\UseCases;

use DateTimeImmutable;
use Src\Shared\Application\Contracts\QueueMonitor;
use Src\Shared\Application\DTOs\HealthReport;
use Src\Shared\Domain\Contracts\DatabaseStatusChecker;

final readonly class CheckHealth
{
    /** Receive the ports that report the status of the database and of the queue. */
    public function __construct(
        private DatabaseStatusChecker $database,
        private QueueMonitor $queue,
    ) {}

    /** Check the application and its dependencies at the given moment. */
    public function execute(DateTimeImmutable $now): HealthReport
    {
        $databaseAvailable = $this->database->isAvailable();

        return new HealthReport(
            databaseAvailable: $databaseAvailable,
            checkedAt: $now,
            queue: $databaseAvailable ? $this->queue->snapshot($now) : null,
        );
    }
}
