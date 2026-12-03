<?php

declare(strict_types=1);

namespace Src\Sales\Purchases\Application\Contracts;

use Src\Credit\Prepaid\Application\DTOs\PrepaidPayment;

interface PurchaseBalance
{
    /**
     * Take the total of the sale from the prepaid balance of the cliente of the request; it joins the running
     * transaction and refuses a total that the balance does not cover.
     */
    public function charge(string $saleId, string $total): PrepaidPayment;
}
