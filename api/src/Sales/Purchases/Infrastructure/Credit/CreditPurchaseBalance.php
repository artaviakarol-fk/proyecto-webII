<?php

declare(strict_types=1);

namespace Src\Sales\Purchases\Infrastructure\Credit;

use Src\Credit\Prepaid\Application\DTOs\PrepaidPayment;
use Src\Credit\Prepaid\Application\UseCases\ChargePrepaidPurchase;
use Src\Sales\Purchases\Application\Contracts\PurchaseBalance;

/** Lets the purchases pay with the prepaid balance through the use case of the credit, never through its domain. */
final readonly class CreditPurchaseBalance implements PurchaseBalance
{
    /** Receive the use case of the credit that charges a purchase to the balance. */
    public function __construct(private ChargePrepaidPurchase $charge) {}

    /** Charge the sale to the balance of the cliente of the request. */
    public function charge(string $saleId, string $total): PrepaidPayment
    {
        return $this->charge->execute($saleId, $total);
    }
}
