<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\DTOs;

/** A recarga that the register received: for whom, how much, the balance it left and when. */
final readonly class TopUpReceipt
{
    /** Hold plain data; amounts are decimal strings in colones. */
    public function __construct(
        public string $id,
        public PrepaidCustomer $customer,
        public string $amount,
        public string $balanceBefore,
        public string $balanceAfter,
        public string $receivedAt,
    ) {}
}
