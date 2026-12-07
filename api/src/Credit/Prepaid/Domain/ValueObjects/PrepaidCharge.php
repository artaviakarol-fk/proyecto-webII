<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\ValueObjects;

use Src\Shared\Domain\ValueObjects\Money;

/** What a sale took from the balance of a cliente: the account it came from and the amount. */
final readonly class PrepaidCharge
{
    /** Hold the account, the sale and the amount. */
    public function __construct(
        public PrepaidAccountId $accountId,
        public string $saleId,
        public Money $amount,
    ) {}
}
