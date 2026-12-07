<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\ValueObjects;

use Src\Shared\Domain\ValueObjects\Identifier;

/** An order to a supplier that the administration scheduled. */
final readonly class SupplierOrderId extends Identifier {}
