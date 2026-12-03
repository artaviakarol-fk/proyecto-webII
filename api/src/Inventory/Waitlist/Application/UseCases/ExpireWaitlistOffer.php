<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\Waitlist\Application\Contracts\OfferDeadlines;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistUnits;
use Src\Inventory\Waitlist\Domain\Contracts\WaitlistRepository;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistStatus;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** The time of an offer ran out: if the cliente paid it is served, if not the units go to the next one in line. */
final readonly class ExpireWaitlistOffer
{
    /** Receive the ports of the negocio, the transaction, the line, the units and the deadlines, and the offering. */
    public function __construct(
        private NegocioContext $context,
        private TransactionRunner $transaction,
        private WaitlistRepository $entries,
        private WaitlistUnits $units,
        private OfferDeadlines $deadlines,
        private OfferToWaitlist $offer,
    ) {}

    /**
     * Close the offer of the place, once. It runs again harmlessly: a place that is no longer offered is left as it
     * is, and one whose reserva still holds its units is checked again when it runs out. Answer the new status.
     */
    public function execute(string $entryId, DateTimeImmutable $now): string
    {
        $negocioId = $this->context->current();

        return $this->transaction->run(function () use ($negocioId, $entryId, $now): string {
            $entry = $this->entries->findForUpdate($negocioId, new WaitlistEntryId($entryId));

            if ($entry === null || $entry->status !== WaitlistStatus::Offered || $entry->reservationId === null) {
                return $entry === null ? 'no_encontrada' : $entry->status->value;
            }

            $reservation = $this->units->statusOf($negocioId, $entry->reservationId, $now);

            if ($reservation === 'activa') {
                // The check ran before the reserva ran out (a clock a little ahead): it is looked at again then.
                $this->deadlines->expireAt($negocioId, $entry->id, $entry->offerExpiresAt ?? $now->modify('+1 minute'));

                return $entry->status->value;
            }

            if ($reservation === 'confirmada') {
                $entry->serve();
                $this->entries->save($entry);

                return $entry->status->value;
            }

            $this->units->release($negocioId, $entry->reservationId, $now);
            $entry->expire();
            $this->entries->save($entry);
            $this->offer->execute($entry->productId->value, $now);

            return $entry->status->value;
        });
    }
}
