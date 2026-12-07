<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Application\UseCases;

use DateTimeImmutable;
use Src\Sales\Reports\Application\Contracts\LiveBoardReader;
use Src\Sales\Reports\Application\DTOs\LiveBoardSnapshot;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The state of the day for the live board; the events of Reverb tell the board when to read it again. */
final readonly class GetLiveBoard
{
    /** A product with this many units available or fewer shows as running low. */
    public const int LOW_STOCK_AT = 5;

    /** How many of the latest sales the board shows. */
    public const int LATEST = 8;

    /** Receive the negocio and the reader. */
    public function __construct(private NegocioContext $context, private LiveBoardReader $reader) {}

    /** Read the board of the current negocio. */
    public function execute(DateTimeImmutable $now): LiveBoardSnapshot
    {
        return $this->reader->snapshot($this->context->current(), $now, self::LOW_STOCK_AT, self::LATEST);
    }
}
