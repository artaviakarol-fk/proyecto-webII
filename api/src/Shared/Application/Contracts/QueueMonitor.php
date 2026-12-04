<?php

declare(strict_types=1);

namespace Src\Shared\Application\Contracts;

use DateTimeImmutable;
use Src\Shared\Application\DTOs\FailedJobSummary;
use Src\Shared\Application\DTOs\QueueSnapshot;

interface QueueMonitor
{
    /** Read the queue at the given moment; null when it cannot be read. */
    public function snapshot(DateTimeImmutable $now): ?QueueSnapshot;

    /**
     * The latest failed jobs, newest first.
     *
     * @return list<FailedJobSummary>
     */
    public function recentFailures(int $limit): array;
}
