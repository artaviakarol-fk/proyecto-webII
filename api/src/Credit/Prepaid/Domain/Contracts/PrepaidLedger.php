<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\Contracts;

use DateTimeImmutable;
use Src\Credit\Prepaid\Domain\Entities\PrepaidAccount;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidAccountId;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCharge;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The prepaid balances of the clientes and their movements, which are only ever added. */
interface PrepaidLedger
{
    /**
     * Lock the balance of the cliente until the transaction ends and read it, creating it at zero the first time. Two
     * movements of the same cliente wait for each other here, so the second one reads the balance the first one left.
     */
    public function lockAccountOf(NegocioId $negocioId, PrepaidCustomerId $customerId): PrepaidAccount;

    /** Lock the balance with this id until the transaction ends and read it. */
    public function lockAccount(NegocioId $negocioId, PrepaidAccountId $accountId): PrepaidAccount;

    /** Read the balance without locking it; a cliente that never had one has zero. */
    public function balanceOf(NegocioId $negocioId, PrepaidCustomerId $customerId): Money;

    /** Add a recarga; answer the id of the movement. */
    public function recordTopUp(NegocioId $negocioId, PrepaidAccount $account, Money $amount, string $userId, DateTimeImmutable $at): string;

    /** Add the compra of a sale. */
    public function recordPurchase(NegocioId $negocioId, PrepaidCharge $charge, string $userId): void;

    /** The compra of a sale that has not been given back yet, if the sale was paid with the balance. */
    public function pendingPurchaseOf(NegocioId $negocioId, string $saleId): ?PrepaidCharge;

    /** Add the devolución of a compra. */
    public function recordRefund(NegocioId $negocioId, PrepaidCharge $charge, string $userId): void;
}
