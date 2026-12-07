<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Shared\Application\Contracts\QueueMonitor;
use Src\Shared\Application\DTOs\FailedJobSummary;
use Src\Shared\Application\DTOs\QueueSnapshot;
use Throwable;

/** Reads the queue from the `jobs` and `failed_jobs` tables, which is where the queue driver of this system keeps them. */
final readonly class DatabaseQueueMonitor implements QueueMonitor
{
    /** Longest error message the panel shows, the three dots that mark a cut included. */
    private const int MESSAGE_LENGTH = 200;

    /** Count the jobs and the failures, and measure how long the oldest due job has waited. */
    public function snapshot(DateTimeImmutable $now): ?QueueSnapshot
    {
        try {
            $pending = DB::table('jobs')->count();
            $oldestDue = DB::table('jobs')
                ->whereNull('reserved_at')
                ->where('available_at', '<=', $now->getTimestamp())
                ->min('available_at');
            $failed = DB::table('failed_jobs')->count();
        } catch (Throwable) {
            return null;
        }

        return new QueueSnapshot(
            pending: $pending,
            failed: $failed,
            oldestPendingSeconds: is_numeric($oldestDue) ? max(0, $now->getTimestamp() - (int) $oldestDue) : 0,
        );
    }

    /** The latest failures, newest first; only the first line of the error, never the payload. */
    public function recentFailures(int $limit): array
    {
        try {
            $rows = DB::table('failed_jobs')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at']);
        } catch (Throwable) {
            return [];
        }

        $failures = [];
        foreach ($rows as $row) {
            $failures[] = new FailedJobSummary(
                id: (string) $row->uuid,
                job: $this->jobName((string) $row->payload),
                queue: (string) $row->queue,
                failedAt: new DateTimeImmutable((string) $row->failed_at),
                message: $this->firstLine((string) $row->exception),
            );
        }

        return $failures;
    }

    /** The short name of the job class, read from the payload. */
    private function jobName(string $payload): string
    {
        $decoded = json_decode($payload, true);
        $name = is_array($decoded) && is_string($decoded['displayName'] ?? null) ? $decoded['displayName'] : 'desconocido';

        return class_basename($name);
    }

    /** The first line of the exception, shortened. */
    private function firstLine(string $exception): string
    {
        $line = strtok($exception, "\n");

        return Str::limit(trim($line === false ? '' : $line), self::MESSAGE_LENGTH - 3);
    }
}
