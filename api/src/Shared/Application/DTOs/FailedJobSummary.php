<?php

declare(strict_types=1);

namespace Src\Shared\Application\DTOs;

use DateTimeImmutable;

/** A job that ran out of attempts: its name, its queue, when it failed and the first line of the error. */
final readonly class FailedJobSummary
{
    /** Carry what an administrator needs to see; the payload and the stack trace stay in the database. */
    public function __construct(
        public string $id,
        public string $job,
        public string $queue,
        public DateTimeImmutable $failedAt,
        public string $message,
    ) {}
}
