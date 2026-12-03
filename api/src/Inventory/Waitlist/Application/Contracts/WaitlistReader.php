<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Application\Contracts;

use Src\Inventory\Waitlist\Application\DTOs\WaitlistEntryDetails;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads the places of a cliente in the lines. */
interface WaitlistReader
{
    /**
     * The places of the cliente that are still open (waiting or offered), the oldest first, with their position.
     *
     * @return list<WaitlistEntryDetails>
     */
    public function openOf(NegocioId $negocioId, string $userId): array;

    /** One place of the cliente, open or not. */
    public function find(NegocioId $negocioId, string $userId, string $entryId): ?WaitlistEntryDetails;
}
