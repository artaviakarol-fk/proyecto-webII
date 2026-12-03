<?php

declare(strict_types=1);

namespace Src\Inventory\Receipts\Infrastructure\Events;

/** A delivery was registered and these products of the negocio have more units. */
final readonly class MercaderiaRecibida
{
    /**
     * Hold the negocio and the products.
     *
     * @param  list<string>  $productIds
     */
    public function __construct(
        public string $negocioId,
        public array $productIds,
    ) {}
}
