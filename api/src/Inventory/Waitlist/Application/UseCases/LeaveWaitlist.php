<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistUnits;
use Src\Inventory\Waitlist\Domain\Contracts\WaitlistRepository;
use Src\Inventory\Waitlist\Domain\Exceptions\WaitlistEntryNotFoundException;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistStatus;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** The cliente leaves a line; if it had an offer, the units go at once to the next one. */
final readonly class LeaveWaitlist
{
    /** Receive the ports of the negocio, the cliente, the transaction, the line and the units, and the offering. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private WaitlistRepository $entries,
        private WaitlistUnits $units,
        private OfferToWaitlist $offer,
    ) {}

    /** Leave the place; a place of somebody else is reported as missing. */
    public function execute(string $entryId, DateTimeImmutable $now): void
    {
        $negocioId = $this->context->current();

        $this->transaction->run(function () use ($negocioId, $entryId, $now): void {
            $entry = $this->entries->findForUpdate($negocioId, new WaitlistEntryId($entryId));

            if ($entry === null || $entry->userId !== $this->user->id()) {
                throw WaitlistEntryNotFoundException::create();
            }

            $hadOffer = $entry->status === WaitlistStatus::Offered;
            $entry->leave();
            $this->entries->save($entry);

            if ($hadOffer && $entry->reservationId !== null) {
                $this->units->release($negocioId, $entry->reservationId, $now);
                $this->offer->execute($entry->productId->value, $now);
            }
        });
    }
}
