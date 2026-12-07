<?php

declare(strict_types=1);

namespace Src\Sales\Sales\Application\Contracts;

use Src\Sales\Sales\Domain\ValueObjects\SaleId;

interface PrepaidCharges
{
    /** Give back to the cliente what a cancelled sale paid with the balance took; it joins the running transaction. */
    public function refund(SaleId $saleId): void;
}
