<?php

declare(strict_types=1);

namespace Src\Shared\Application\DTOs;

/** What the queue holds right now: the jobs that wait, the ones that failed and how long the oldest one has waited. */
final readonly class QueueSnapshot
{
    /** Seconds a job may wait before the worker is considered behind. */
    public const int DELAYED_AFTER_SECONDS = 300;

    /** Carry the counts of the queue. */
    public function __construct(
        public int $pending,
        public int $failed,
        public int $oldestPendingSeconds,
    ) {}

    /** The oldest job has waited longer than it should: the worker is stopped or cannot keep up. */
    public function isDelayed(): bool
    {
        return $this->oldestPendingSeconds > self::DELAYED_AFTER_SECONDS;
    }
}
