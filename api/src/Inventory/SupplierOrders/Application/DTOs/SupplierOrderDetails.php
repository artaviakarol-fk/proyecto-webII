<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\DTOs;

/** An order to a supplier with its reminders, as the administration sees it. */
final readonly class SupplierOrderDetails
{
    /**
     * Hold plain data; dates are YYYY-MM-DD. The calendar state is sin_calendario, pendiente, sincronizado or fallido.
     *
     * @param  list<array{tipo: string, anticipacion: string, programado_para: string, estado: string}>  $reminders
     */
    public function __construct(
        public string $id,
        public string $supplier,
        public ?string $detail,
        public string $orderDate,
        public string $deliveryDate,
        public string $status,
        public array $reminders,
        public string $calendar = 'sin_calendario',
    ) {}
}
