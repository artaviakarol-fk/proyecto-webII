<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Application\DTOs;

/** How the day of the negocio stands right now: what the live board shows before any event arrives. */
final readonly class LiveBoardSnapshot
{
    /**
     * Hold plain data; amounts are decimal strings in colones.
     *
     * @param  list<array{venta_id: string, estado: string, total: string, metodo_pago: string, cajero: string, momento: string}>  $latestSales
     * @param  list<array{producto_id: string, nombre: string, disponible: int}>  $lowStock
     */
    public function __construct(
        public string $date,
        public int $salesCount,
        public string $salesTotal,
        public int $activeReservations,
        public string $fiadoOwed,
        public array $latestSales,
        public array $lowStock,
    ) {}
}
