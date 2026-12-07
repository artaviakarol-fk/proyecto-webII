<?php

declare(strict_types=1);

namespace Src\Shared\Application\DTOs;

use DateTimeImmutable;

final readonly class HealthReport
{
    /** Carry the result of a health check; the queue is null when it cannot be read. */
    public function __construct(
        public bool $databaseAvailable,
        public DateTimeImmutable $checkedAt,
        public ?QueueSnapshot $queue,
    ) {}

    /** The state of the queue: ok, delayed (the worker is behind) or unavailable (it cannot be read). */
    public function queueStatus(): string
    {
        return match (true) {
            $this->queue === null => 'unavailable',
            $this->queue->isDelayed() => 'delayed',
            default => 'ok',
        };
    }

    /** The application is healthy when every dependency answers and the queue is up to date. */
    public function isHealthy(): bool
    {
        return $this->databaseAvailable && $this->queueStatus() === 'ok';
    }
}
