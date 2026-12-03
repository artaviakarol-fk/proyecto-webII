<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Application\DTOs\SupplierOrderDetails;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The orders to suppliers of the negocio. */
final readonly class ListSupplierOrders
{
    /** Receive the negocio and the reader. */
    public function __construct(private NegocioContext $context, private SupplierOrderReader $reader) {}

    /**
     * The scheduled orders, and the closed ones too when asked for.
     *
     * @return list<SupplierOrderDetails>
     */
    public function execute(bool $withClosed): array
    {
        return $this->reader->orders($this->context->current(), $withClosed);
    }
}
