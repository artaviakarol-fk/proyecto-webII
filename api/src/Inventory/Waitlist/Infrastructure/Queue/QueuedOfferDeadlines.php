<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Queue;

use DateTimeImmutable;
use Src\Inventory\Waitlist\Application\Contracts\OfferDeadlines;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Inventory\Waitlist\Infrastructure\Jobs\ExpireWaitlistOfferJob;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Puts the end of an offer in the queue, delayed until it runs out. */
final readonly class QueuedOfferDeadlines implements OfferDeadlines
{
    /** Dispatch the job after the transaction commits, so it never looks at an offer that was rolled back. */
    public function expireAt(NegocioId $negocioId, WaitlistEntryId $entryId, DateTimeImmutable $moment): void
    {
        ExpireWaitlistOfferJob::dispatch($entryId->value, $negocioId->value)->delay($moment)->afterCommit();
    }
}
