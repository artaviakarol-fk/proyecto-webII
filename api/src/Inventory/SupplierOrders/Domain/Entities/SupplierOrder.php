<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Entities;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Domain\Exceptions\SupplierOrderNotScheduledException;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderId;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderStatus;
use Src\Shared\Domain\Exceptions\InvalidValueException;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** An order the administration will place with a supplier, and the day its delivery is expected. */
final class SupplierOrder
{
    /** Longest name of a supplier. */
    public const int MAX_SUPPLIER = 120;

    /** Longest note about what is ordered. */
    public const int MAX_DETAIL = 500;

    /** Hold the state of the order. */
    private function __construct(
        public readonly SupplierOrderId $id,
        public readonly NegocioId $negocioId,
        public readonly string $supplier,
        public readonly ?string $detail,
        public readonly DateTimeImmutable $orderDate,
        public readonly DateTimeImmutable $deliveryDate,
        public SupplierOrderStatus $status,
        public readonly string $createdBy,
    ) {}

    /** Schedule an order from today on; its delivery cannot come before the day it is ordered. */
    public static function schedule(
        SupplierOrderId $id,
        NegocioId $negocioId,
        string $supplier,
        ?string $detail,
        DateTimeImmutable $orderDate,
        DateTimeImmutable $deliveryDate,
        string $createdBy,
        DateTimeImmutable $today,
    ): self {
        $supplier = trim($supplier);
        $detail = $detail === null || trim($detail) === '' ? null : trim($detail);

        if ($supplier === '' || mb_strlen($supplier) > self::MAX_SUPPLIER || ($detail !== null && mb_strlen($detail) > self::MAX_DETAIL)) {
            throw new InvalidValueException('supplier_orders.text_invalid', ['supplier' => self::MAX_SUPPLIER, 'detail' => self::MAX_DETAIL]);
        }

        if ($orderDate->format('Y-m-d') < $today->format('Y-m-d')) {
            throw new InvalidValueException('supplier_orders.order_date_past');
        }

        if ($deliveryDate->format('Y-m-d') < $orderDate->format('Y-m-d')) {
            throw new InvalidValueException('supplier_orders.delivery_before_order');
        }

        return new self($id, $negocioId, $supplier, $detail, $orderDate, $deliveryDate, SupplierOrderStatus::Scheduled, $createdBy);
    }

    /** Rebuild an order read from the storage. */
    public static function reconstitute(
        SupplierOrderId $id,
        NegocioId $negocioId,
        string $supplier,
        ?string $detail,
        DateTimeImmutable $orderDate,
        DateTimeImmutable $deliveryDate,
        SupplierOrderStatus $status,
        string $createdBy,
    ): self {
        return new self($id, $negocioId, $supplier, $detail, $orderDate, $deliveryDate, $status, $createdBy);
    }

    /** The delivery arrived. */
    public function receive(): void
    {
        $this->assertScheduled();
        $this->status = SupplierOrderStatus::Received;
    }

    /** The order will not be placed. */
    public function cancel(): void
    {
        $this->assertScheduled();
        $this->status = SupplierOrderStatus::Cancelled;
    }

    /** Only a scheduled order can be received or cancelled. */
    private function assertScheduled(): void
    {
        if ($this->status !== SupplierOrderStatus::Scheduled) {
            throw SupplierOrderNotScheduledException::create();
        }
    }
}
