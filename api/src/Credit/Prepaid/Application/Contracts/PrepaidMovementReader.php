<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\Contracts;

use Src\Credit\Prepaid\Application\DTOs\PrepaidMovementData;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads the prepaid ledger of a cliente. */
interface PrepaidMovementReader
{
    /**
     * The latest movements of the cliente, the newest first.
     *
     * @return list<PrepaidMovementData>
     */
    public function latestOf(NegocioId $negocioId, PrepaidCustomerId $customerId, int $limit): array;
}
