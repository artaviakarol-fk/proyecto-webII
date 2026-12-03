<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Application\Contracts;

use DateTimeImmutable;
use Src\Sales\Reports\Application\DTOs\LiveBoardSnapshot;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads how the day of the negocio stands for the live board. */
interface LiveBoardReader
{
    /** The sales of the day, the active reservas, what is owed on fiado, the latest sales and the stock that runs low. */
    public function snapshot(NegocioId $negocioId, DateTimeImmutable $now, int $lowStockAt, int $latest): LiveBoardSnapshot;
}
