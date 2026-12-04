<?php

declare(strict_types=1);

namespace Tests\Support\Shared;

use DateTimeImmutable;
use Src\Shared\Application\Contracts\QueueMonitor;
use Src\Shared\Application\DTOs\FailedJobSummary;
use Src\Shared\Application\DTOs\QueueSnapshot;

final readonly class FakeQueueMonitor implements QueueMonitor
{
    /**
     * Answer the given snapshot and failures without touching a database.
     *
     * @param  list<FailedJobSummary>  $failures
     */
    public function __construct(private ?QueueSnapshot $snapshot, private array $failures = []) {}

    public function snapshot(DateTimeImmutable $now): ?QueueSnapshot
    {
        return $this->snapshot;
    }

    public function recentFailures(int $limit): array
    {
        return array_slice($this->failures, 0, $limit);
    }
}
