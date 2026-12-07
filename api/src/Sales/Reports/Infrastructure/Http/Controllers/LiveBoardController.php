<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Infrastructure\Http\Controllers;

use Src\Sales\Reports\Application\UseCases\GetLiveBoard;
use Src\Sales\Reports\Infrastructure\Http\Resources\LiveBoardResource;

final readonly class LiveBoardController
{
    /**
     * How the day stands, for the live board of the administration.
     *
     * The board reads this when it opens and again when Reverb announces a change on the private channel
     * `negocio.{id}`: venta.cobrada, venta.anulada, stock.actualizado, fiado.actualizado, reserva.creada and
     * reserva.cancelada.
     */
    public function __invoke(GetLiveBoard $board): LiveBoardResource
    {
        return new LiveBoardResource($board->execute(now()->toDateTimeImmutable()));
    }
}
