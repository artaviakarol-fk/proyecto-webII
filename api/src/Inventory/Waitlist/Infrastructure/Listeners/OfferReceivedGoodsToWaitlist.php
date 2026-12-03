<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Listeners;

use Src\Inventory\Receipts\Infrastructure\Events\MercaderiaRecibida;
use Src\Inventory\Waitlist\Application\UseCases\OfferToWaitlist;

/** When a delivery arrives, the units of each product go first to the clientes in its line. */
final readonly class OfferReceivedGoodsToWaitlist
{
    /** Receive the use case that offers free units to the line. */
    public function __construct(private OfferToWaitlist $offer) {}

    /** Offer each product of the delivery; it runs inside the transaction of the delivery. */
    public function handle(MercaderiaRecibida $event): void
    {
        $now = now()->toDateTimeImmutable();

        foreach ($event->productIds as $productId) {
            $this->offer->execute($productId, $now);
        }
    }
}
