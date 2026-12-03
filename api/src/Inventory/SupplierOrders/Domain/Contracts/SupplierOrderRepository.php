<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Domain\Contracts;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Domain\Entities\SupplierOrder;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderId;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The orders to suppliers and their reminders. */
interface SupplierOrderRepository
{
    /** Generate the identity for a new order. */
    public function nextId(): SupplierOrderId;

    /** Insert a new order. */
    public function add(SupplierOrder $order, DateTimeImmutable $now): void;

    /** Store the new status of an order. */
    public function save(SupplierOrder $order, DateTimeImmutable $now): void;

    /** Find an order of the negocio and lock it until the transaction ends. */
    public function findForUpdate(NegocioId $negocioId, SupplierOrderId $id): ?SupplierOrder;

    /** Insert a reminder of the order, waiting for its moment; answer its id. */
    public function addReminder(SupplierOrder $order, string $type, string $notice, DateTimeImmutable $at): string;

    /** Mark the reminders of the order that have not gone out as discarded. */
    public function discardPendingReminders(NegocioId $negocioId, SupplierOrderId $id, DateTimeImmutable $now): int;
}
