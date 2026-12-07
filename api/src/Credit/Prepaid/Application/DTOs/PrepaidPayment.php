<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Application\DTOs;

/** A purchase paid with the balance: the sale, what it cost and the balance that remains. */
final readonly class PrepaidPayment
{
    /** Hold plain data; amounts are decimal strings in colones. */
    public function __construct(
        public string $saleId,
        public string $total,
        public string $balanceAfter,
    ) {}
}
