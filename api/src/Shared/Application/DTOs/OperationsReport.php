<?php

declare(strict_types=1);

namespace Src\Shared\Application\DTOs;

/** How the system is doing: its health checks and the latest failed jobs. */
final readonly class OperationsReport
{
    /**
     * Carry the health report and the latest failed jobs, newest first.
     *
     * @param  list<FailedJobSummary>  $failures
     */
    public function __construct(
        public HealthReport $health,
        public array $failures,
    ) {}
}
