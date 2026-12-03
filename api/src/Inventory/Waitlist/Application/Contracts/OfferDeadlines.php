<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\Contracts;

use DateTimeImmutable;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Schedules the check of an offer for when it runs out, so the line moves on without anybody watching. */
interface OfferDeadlines
{
    /** Check the offer of the place at that moment; it is scheduled only if the running transaction commits. */
    public function expireAt(NegocioId $negocioId, WaitlistEntryId $entryId, DateTimeImmutable $moment): void;
}
