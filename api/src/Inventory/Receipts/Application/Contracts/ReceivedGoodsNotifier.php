<?php

declare(strict_types=1);

namespace Src\Inventory\Receipts\Application\Contracts;

use Src\Shared\Domain\ValueObjects\NegocioId;

/** Tells the rest of the system that a delivery added units to some products, inside the transaction that adds them. */
interface ReceivedGoodsNotifier
{
    /**
     * Announce the products that received units.
     *
     * @param  list<string>  $productIds
     */
    public function received(NegocioId $negocioId, array $productIds): void;
}
