<?php

declare(strict_types=1);

namespace Src\Sales\Reports\Infrastructure\Persistence\Queries;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Src\Sales\Reports\Application\Contracts\LiveBoardReader;
use Src\Sales\Reports\Application\DTOs\LiveBoardSnapshot;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads the board with a few aggregated queries; Row Level Security keeps them inside the negocio. */
final readonly class DatabaseLiveBoardReader implements LiveBoardReader
{
    /** Read every part of the board for the day of the negocio (Costa Rica time). */
    public function snapshot(NegocioId $negocioId, DateTimeImmutable $now, int $lowStockAt, int $latest): LiveBoardSnapshot
    {
        $start = CarbonImmutable::instance($now)->startOfDay();
        $end = $start->addDay();

        $sales = DB::table('ventas')
            ->where('negocio_id', $negocioId->value)
            ->where('estado', 'cobrada')
            ->where('cobrada_at', '>=', $start)
            ->where('cobrada_at', '<', $end)
            ->selectRaw('count(*) as cantidad, coalesce(sum(total), 0) as total')
            ->first();

        $reservations = DB::table('reservas')
            ->where('negocio_id', $negocioId->value)
            ->where('estado', 'activa')
            ->where('expira_en', '>', $now)
            ->count();

        $owed = DB::table('clientes')->where('negocio_id', $negocioId->value)->sum('saldo_actual');

        return new LiveBoardSnapshot(
            $start->format('Y-m-d'),
            (int) ($sales->cantidad ?? 0),
            Money::fromDecimal((string) ($sales->total ?? '0'))->toDecimal(),
            $reservations,
            Money::fromDecimal(number_format((float) $owed, 2, '.', ''))->toDecimal(),
            $this->latestSales($negocioId, $start, $end, $latest),
            $this->lowStock($negocioId, $now, $lowStockAt),
        );
    }

    /**
     * The latest sales of the day that were paid or cancelled, the newest first.
     *
     * @return list<array{venta_id: string, estado: string, total: string, metodo_pago: string, cajero: string, momento: string}>
     */
    private function latestSales(NegocioId $negocioId, CarbonImmutable $start, CarbonImmutable $end, int $latest): array
    {
        return array_values(DB::table('ventas as v')
            ->join('users as u', 'u.id', '=', 'v.cajero_id')
            ->where('v.negocio_id', $negocioId->value)
            ->whereIn('v.estado', ['cobrada', 'anulada'])
            ->whereRaw('coalesce(v.anulada_at, v.cobrada_at) >= ?', [$start])
            ->whereRaw('coalesce(v.anulada_at, v.cobrada_at) < ?', [$end])
            ->orderByRaw('coalesce(v.anulada_at, v.cobrada_at) desc')
            ->limit($latest)
            ->get(['v.id', 'v.estado', 'v.total', 'v.metodo_pago', 'u.nombre', DB::raw('coalesce(v.anulada_at, v.cobrada_at) as momento')])
            ->map(function (object $row): array {
                /** @var object{id: string, estado: string, total: string, metodo_pago: string, nombre: string, momento: string} $row */
                return [
                    'venta_id' => $row->id,
                    'estado' => $row->estado,
                    'total' => $row->total,
                    'metodo_pago' => $row->metodo_pago,
                    'cajero' => $row->nombre,
                    'momento' => CarbonImmutable::parse($row->momento)->toAtomString(),
                ];
            })
            ->all());
    }

    /**
     * The products with few units that anybody can buy, the emptiest first.
     *
     * @return list<array{producto_id: string, nombre: string, disponible: int}>
     */
    private function lowStock(NegocioId $negocioId, DateTimeImmutable $now, int $lowStockAt): array
    {
        $rows = DB::select(<<<'SQL'
            SELECT p.id, p.nombre,
                   GREATEST(0, p.stock
                       - COALESCE((SELECT sum(u.cantidad) FROM unidades_vencidas u WHERE u.producto_id = p.id AND u.estado = 'activa'), 0)
                       - COALESCE((SELECT sum(r.cantidad) FROM reservas r WHERE r.producto_id = p.id AND r.estado = 'activa' AND r.expira_en > ?), 0)
                   ) AS disponible
              FROM productos p
             WHERE p.negocio_id = ? AND p.deleted_at IS NULL
             ORDER BY disponible, p.nombre
             LIMIT 50
            SQL, [$now, $negocioId->value]);

        $low = [];

        foreach ($rows as $row) {
            /** @var object{id: string, nombre: string, disponible: int|string} $row */
            if ((int) $row->disponible <= $lowStockAt && count($low) < 8) {
                $low[] = ['producto_id' => $row->id, 'nombre' => $row->nombre, 'disponible' => (int) $row->disponible];
            }
        }

        return $low;
    }
}
