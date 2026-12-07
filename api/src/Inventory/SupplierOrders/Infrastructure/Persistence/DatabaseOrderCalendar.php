<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderStatus;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The calendar of each negocio in calendarios_negocio and the events of each order in pedidos_proveedor. */
final readonly class DatabaseOrderCalendar implements CalendarLinks, OrderCalendarRecords
{
    /** Read the calendar of the negocio. */
    public function calendarOf(NegocioId $negocioId): ?string
    {
        $id = DB::table('calendarios_negocio')->where('negocio_id', $negocioId->value)->value('calendario_id');

        return is_string($id) ? $id : null;
    }

    /** Insert or replace the calendar of the negocio. */
    public function link(NegocioId $negocioId, string $calendarId, string $userId, DateTimeImmutable $now): void
    {
        DB::table('calendarios_negocio')->upsert(
            [['negocio_id' => $negocioId->value, 'calendario_id' => $calendarId, 'conectado_por' => $userId, 'created_at' => $now, 'updated_at' => $now]],
            ['negocio_id'],
            ['calendario_id', 'conectado_por', 'updated_at'],
        );
    }

    /** Delete the calendar of the negocio. */
    public function unlink(NegocioId $negocioId): void
    {
        DB::table('calendarios_negocio')->where('negocio_id', $negocioId->value)->delete();
    }

    /** Lock the order with its events. */
    public function lockForSync(NegocioId $negocioId, string $orderId): ?array
    {
        $row = DB::table('pedidos_proveedor')
            ->where('negocio_id', $negocioId->value)
            ->where('id', $orderId)
            ->lockForUpdate()
            ->first(['proveedor', 'detalle', 'fecha_pedido', 'fecha_entrega', 'estado', 'evento_pedido_google', 'evento_entrega_google']);

        if ($row === null) {
            return null;
        }

        /** @var object{proveedor: string, detalle: string|null, fecha_pedido: string, fecha_entrega: string, estado: string, evento_pedido_google: string|null, evento_entrega_google: string|null} $row */
        return [
            'supplier' => $row->proveedor,
            'detail' => $row->detalle,
            'order_date' => substr($row->fecha_pedido, 0, 10),
            'delivery_date' => substr($row->fecha_entrega, 0, 10),
            'status' => $row->estado,
            'order_event' => $row->evento_pedido_google,
            'delivery_event' => $row->evento_entrega_google,
        ];
    }

    /** The order waits for the queue. */
    public function markPending(NegocioId $negocioId, string $orderId, DateTimeImmutable $now): void
    {
        $this->order($negocioId, $orderId)->update(['calendario_estado' => 'pendiente', 'calendario_error' => null, 'updated_at' => $now]);
    }

    /** Store the events and the result. */
    public function recordSync(NegocioId $negocioId, string $orderId, ?string $orderEvent, ?string $deliveryEvent, string $state, DateTimeImmutable $now): void
    {
        $this->order($negocioId, $orderId)->update([
            'evento_pedido_google' => $orderEvent,
            'evento_entrega_google' => $deliveryEvent,
            'calendario_estado' => $state,
            'calendario_error' => null,
            'updated_at' => $now,
        ]);
    }

    /** Keep the error of the last attempt. */
    public function recordFailure(NegocioId $negocioId, string $orderId, string $error, DateTimeImmutable $now): void
    {
        $this->order($negocioId, $orderId)->update(['calendario_estado' => 'fallido', 'calendario_error' => $error, 'updated_at' => $now]);
    }

    /** The scheduled and received orders, plus the cancelled ones that still have events to delete. */
    public function openOrders(NegocioId $negocioId): array
    {
        return array_values(array_map('strval', DB::table('pedidos_proveedor')
            ->where('negocio_id', $negocioId->value)
            ->where(fn ($query) => $query
                ->whereIn('estado', [SupplierOrderStatus::Scheduled->value, SupplierOrderStatus::Received->value])
                ->orWhereNotNull('evento_pedido_google')
                ->orWhereNotNull('evento_entrega_google'))
            ->orderBy('fecha_pedido')
            ->pluck('id')
            ->all()));
    }

    /** The pending orders older than the first moment and the failed ones older than the second. */
    public function stalled(NegocioId $negocioId, DateTimeImmutable $pendingBefore, DateTimeImmutable $failedBefore): array
    {
        return array_values(array_map('strval', DB::table('pedidos_proveedor')
            ->where('negocio_id', $negocioId->value)
            ->where(fn ($query) => $query
                ->where(fn ($pending) => $pending->where('calendario_estado', 'pendiente')->where('updated_at', '<', $pendingBefore))
                ->orWhere(fn ($failed) => $failed->where('calendario_estado', 'fallido')->where('updated_at', '<', $failedBefore)))
            ->orderBy('updated_at')
            ->pluck('id')
            ->all()));
    }

    /** Clear the events and the state of every order of the negocio. */
    public function forgetEvents(NegocioId $negocioId, DateTimeImmutable $now): void
    {
        DB::table('pedidos_proveedor')->where('negocio_id', $negocioId->value)->update([
            'evento_pedido_google' => null,
            'evento_entrega_google' => null,
            'calendario_estado' => 'sin_calendario',
            'calendario_error' => null,
            'updated_at' => $now,
        ]);
    }

    /** The query of one order of the negocio. */
    private function order(NegocioId $negocioId, string $orderId): Builder
    {
        return DB::table('pedidos_proveedor')->where('negocio_id', $negocioId->value)->where('id', $orderId);
    }
}
