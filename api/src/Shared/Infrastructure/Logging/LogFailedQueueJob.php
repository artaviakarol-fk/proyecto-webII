<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\Logging;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;

/** A job that ran out of attempts leaves a line in the log with its name, its queue and the error. */
final readonly class LogFailedQueueJob
{
    /** Write the failure; the context of the request that queued the job (negocio, account) comes with it. */
    public function handle(JobFailed $event): void
    {
        Log::error('Un trabajo de la cola falló.', [
            'trabajo' => $event->job->resolveName(),
            'cola' => $event->job->getQueue(),
            'intentos' => $event->job->attempts(),
            'error' => $event->exception->getMessage(),
        ]);
    }
}
