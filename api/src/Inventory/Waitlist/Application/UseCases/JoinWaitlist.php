<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\UseCases;

use Src\Inventory\Shared\Domain\ValueObjects\ProductId;
use Src\Inventory\Waitlist\Application\Contracts\WaitlistReader;
use Src\Inventory\Waitlist\Application\DTOs\WaitlistEntryDetails;
use Src\Inventory\Waitlist\Domain\Contracts\WaitlistRepository;
use Src\Inventory\Waitlist\Domain\Entities\WaitlistEntry;
use Src\Inventory\Waitlist\Domain\Exceptions\WaitlistEntryNotFoundException;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;

/** US-402: the cliente joins the line of a sold-out product, asking for some units. */
final readonly class JoinWaitlist
{
    /** Receive the ports of the negocio, the cliente, the transaction, the line and its reader. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private WaitlistRepository $entries,
        private WaitlistReader $reader,
    ) {}

    /** Add the cliente at the end of the line; a product with units to reserve, or a second place, is refused. */
    public function execute(string $productId, int $quantity): WaitlistEntryDetails
    {
        $negocioId = $this->context->current();
        $entry = WaitlistEntry::join($this->entries->nextId(), $negocioId, new ProductId($productId), $this->user->id(), $quantity);

        $this->transaction->run(fn () => $this->entries->join($entry));

        return $this->reader->find($negocioId, $this->user->id(), $entry->id->value) ?? throw WaitlistEntryNotFoundException::create();
    }
}
