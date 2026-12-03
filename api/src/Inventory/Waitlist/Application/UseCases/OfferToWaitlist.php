<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Inventory\Waitlist\Application\Contracts\OfferDeadlines;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistUnits;
use Src\Inventory\Waitlist\Domain\Contracts\WaitlistRepository;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** Units of a product are free again: they are offered to the clientes in its line, the first one first. */
final readonly class OfferToWaitlist
{
    /** Receive the ports of the negocio, the transaction, the line, the units and the deadlines. */
    public function __construct(
        private NegocioContext $context,
        private TransactionRunner $transaction,
        private WaitlistRepository $entries,
        private WaitlistUnits $units,
        private OfferDeadlines $deadlines,
    ) {}

    /**
     * Hold the free units for the clientes waiting, in the order they joined, each one for what it asked or what is
     * left, and schedule the end of each offer. The product stays locked from the count to the last reserva, so a
     * cliente in the shop cannot take the units in between. Answer how many clientes got an offer.
     */
    public function execute(string $productId, DateTimeImmutable $now): int
    {
        $negocioId = $this->context->current();
        $product = new ProductId($productId);

        return $this->transaction->run(function () use ($negocioId, $product, $now): int {
            $available = $this->units->lockAvailable($negocioId, $product, $now);
            $offered = 0;

            foreach ($available > 0 ? $this->entries->waitingFor($negocioId, $product) : [] as $entry) {
                if ($available === 0) {
                    break;
                }

                $units = min($entry->quantity, $available);
                $hold = $this->units->hold($negocioId, $product, $entry->userId, $units, $now);
                $entry->offer($hold['id'], $units, $hold['expires_at']);
                $this->entries->save($entry);
                $this->deadlines->expireAt($negocioId, $entry->id, $hold['expires_at']);
                $available -= $units;
                $offered++;
            }

            return $offered;
        });
    }
}
