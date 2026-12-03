<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Application\Contracts;

use DateTimeImmutable;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\NegocioId;

interface DailyClosingReader
{
    /**
     * What the negocio collected on a day, by way of paying: only paid sales count, on the day they were paid, and
     * a cancelled or still open one never does. A way of paying with no sales is left out.
     *
     * @return array<string, array{count: int, total: Money}> Keyed by the way of paying.
     */
    public function collectedOn(NegocioId $negocioId, DateTimeImmutable $day): array;

    /**
     * The cash the register received on a day to load into prepaid balances: how many recargas and their sum. It is
     * money in the drawer, but not a sale.
     *
     * @return array{count: int, total: Money}
     */
    public function topUpsOn(NegocioId $negocioId, DateTimeImmutable $day): array;
}
