<?php

declare(strict_types=1);

namespace Src\Sales\Sales\Infrastructure\Credit;

use Src\Credit\Prepaid\Application\UseCases\RefundPrepaidPurchase;
use Src\Sales\Sales\Application\Contracts\PrepaidCharges;
use Src\Sales\Sales\Domain\ValueObjects\SaleId;

/** Lets the sales give a purchase back to the balance through the use case of the credit, never through its domain. */
final readonly class CreditPrepaidCharges implements PrepaidCharges
{
    /** Receive the use case of the credit that gives back the compra of a sale. */
    public function __construct(private RefundPrepaidPurchase $refund) {}

    /** Give back the compra of the sale, if it had one. */
    public function refund(SaleId $saleId): void
    {
        $this->refund->execute($saleId->value);
    }
}
