<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Sales\Reports\Application\DTOs\LiveBoardSnapshot;

/**
 * @property-read LiveBoardSnapshot $resource
 */
final class LiveBoardResource extends JsonResource
{
    /** Wrap the board. */
    public function __construct(private readonly LiveBoardSnapshot $board)
    {
        parent::__construct($board);
    }

    /**
     * The state of the day: paid sales and their total, active reservas, what is owed on fiado, the latest sales
     * (`estado` cobrada or anulada) and the products that run low. Amounts are colones.
     *
     * @return array{fecha: string, ventas_cobradas: int, total_ventas: float, reservas_activas: int, fiado_pendiente: float, ultimas_ventas: list<array{venta_id: string, estado: string, total: float, metodo_pago: string, cajero: string, momento: string}>, stock_bajo: list<array{producto_id: string, nombre: string, disponible: int}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'fecha' => $this->board->date,
            'ventas_cobradas' => $this->board->salesCount,
            'total_ventas' => (float) $this->board->salesTotal,
            'reservas_activas' => $this->board->activeReservations,
            'fiado_pendiente' => (float) $this->board->fiadoOwed,
            'ultimas_ventas' => $this->latestSales(),
            'stock_bajo' => $this->board->lowStock,
        ];
    }

    /**
     * The latest sales with their total in colones.
     *
     * @return list<array{venta_id: string, estado: string, total: float, metodo_pago: string, cajero: string, momento: string}>
     */
    private function latestSales(): array
    {
        $sales = [];
        foreach ($this->board->latestSales as $sale) {
            $sales[] = [
                'venta_id' => $sale['venta_id'],
                'estado' => $sale['estado'],
                'total' => (float) $sale['total'],
                'metodo_pago' => $sale['metodo_pago'],
                'cajero' => $sale['cajero'],
                'momento' => $sale['momento'],
            ];
        }

        return $sales;
    }
}
