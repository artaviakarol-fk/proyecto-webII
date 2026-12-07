<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\Contracts;

use Src\Credit\Prepaid\Application\DTOs\PrepaidCustomer;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Finds the clientes of a negocio, the accounts with the cliente role that can hold a prepaid balance. */
interface PrepaidCustomers
{
    /** The active cliente of the negocio with this email; a member of the staff or another negocio is not found. */
    public function findActiveByEmail(NegocioId $negocioId, string $email): ?PrepaidCustomer;
}
