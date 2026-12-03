<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\Contracts;

use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Inventory\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Inventory\Waitlist\Domain\Exceptions\AlreadyInWaitlistException;
use Src\Inventory\Waitlist\Domain\Exceptions\ProductNotSoldOutException;
use Src\Inventory\Waitlist\Domain\ValueObjects\WaitlistEntryId;
use Src\Shared\Domain\ValueObjects\NegocioId;

interface WaitlistRepository
{
    /** Generate the identity for a new place. */
    public function nextId(): WaitlistEntryId;

    /**
     * Add the cliente to the line after locking the product row, so the product is still sold out when it is added
     * and units that arrive at the same moment are offered to it.
     *
     * @throws ProductNotSoldOutException when the product has units that can be reserved
     * @throws AlreadyInWaitlistException when the cliente is already in the line of the product
     */
    public function join(WaitlistEntry $entry): void;

    /** Store the new state of a place. */
    public function save(WaitlistEntry $entry): void;

    /** Find a place of the negocio and lock it until the transaction ends. */
    public function findForUpdate(NegocioId $negocioId, WaitlistEntryId $id): ?WaitlistEntry;

    /**
     * The clientes waiting for the product, in the order they joined, locked until the transaction ends.
     *
     * @return list<WaitlistEntry>
     */
    public function waitingFor(NegocioId $negocioId, ProductId $productId): array;
}
