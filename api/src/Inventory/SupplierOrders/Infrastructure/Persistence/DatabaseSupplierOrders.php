<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Application\DTOs\ReminderDetails;
use Src\Inventory\SupplierOrders\Application\DTOs\SupplierOrderDetails;
use Src\Inventory\SupplierOrders\Domain\Contracts\SupplierOrderRepository;
use Src\Inventory\SupplierOrders\Domain\Entities\SupplierOrder;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderId;
use Src\Inventory\SupplierOrders\Domain\ValueObjects\SupplierOrderStatus;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** The orders in pedidos_proveedor and their reminders in recordatorios, with the query builder. */
final readonly class DatabaseSupplierOrders implements Reminders, SupplierOrderReader, SupplierOrderRepository
{
    /** Generate a time-ordered UUID. */
    public function nextId(): SupplierOrderId
    {
        return new SupplierOrderId((string) Str::uuid7());
    }

    /** Insert the order. */
    public function add(SupplierOrder $order, DateTimeImmutable $now): void
    {
        DB::table('pedidos_proveedor')->insert([
            'id' => $order->id->value,
            'negocio_id' => $order->negocioId->value,
            'proveedor' => $order->supplier,
            'detalle' => $order->detail,
            'fecha_pedido' => $order->orderDate->format('Y-m-d'),
            'fecha_entrega' => $order->deliveryDate->format('Y-m-d'),
            'estado' => $order->status->value,
            'creado_por' => $order->createdBy,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** Write the status of the order. */
    public function save(SupplierOrder $order, DateTimeImmutable $now): void
    {
        DB::table('pedidos_proveedor')
            ->where('negocio_id', $order->negocioId->value)
            ->where('id', $order->id->value)
            ->update(['estado' => $order->status->value, 'updated_at' => $now]);
    }

    /** Lock the order and rebuild it. */
    public function findForUpdate(NegocioId $negocioId, SupplierOrderId $id): ?SupplierOrder
    {
        $row = DB::table('pedidos_proveedor')->where('negocio_id', $negocioId->value)->where('id', $id->value)->lockForUpdate()->first();

        if ($row === null) {
            return null;
        }

        /** @var object{id: string, negocio_id: string, proveedor: string, detalle: string|null, fecha_pedido: string, fecha_entrega: string, estado: string, creado_por: string} $row */
        return SupplierOrder::reconstitute(
            new SupplierOrderId($row->id),
            new NegocioId($row->negocio_id),
            $row->proveedor,
            $row->detalle,
            new DateTimeImmutable($row->fecha_pedido),
            new DateTimeImmutable($row->fecha_entrega),
            SupplierOrderStatus::from($row->estado),
            $row->creado_por,
        );
    }

    /** Insert a reminder waiting for its moment. */
    public function addReminder(SupplierOrder $order, string $type, string $notice, DateTimeImmutable $at): string
    {
        $id = (string) Str::uuid7();

        DB::table('recordatorios')->insert([
            'id' => $id,
            'negocio_id' => $order->negocioId->value,
            'pedido_id' => $order->id->value,
            'tipo' => $type,
            'anticipacion' => $notice,
            'programado_para' => $at,
            'estado' => 'programado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    /** Discard the reminders of the order still waiting. */
    public function discardPendingReminders(NegocioId $negocioId, SupplierOrderId $id, DateTimeImmutable $now): int
    {
        return DB::table('recordatorios')
            ->where('negocio_id', $negocioId->value)
            ->where('pedido_id', $id->value)
            ->where('estado', 'programado')
            ->update(['estado' => 'descartado', 'updated_at' => $now]);
    }

    /** Lock the reminder with the status of its order. */
    public function lock(NegocioId $negocioId, string $reminderId): ?array
    {
        $row = DB::table('recordatorios as r')
            ->join('pedidos_proveedor as p', 'p.id', '=', 'r.pedido_id')
            ->where('r.negocio_id', $negocioId->value)
            ->where('r.id', $reminderId)
            ->lockForUpdate()
            ->first(['r.estado', 'r.programado_para', 'p.estado as estado_pedido']);

        if ($row === null) {
            return null;
        }

        /** @var object{estado: string, programado_para: string, estado_pedido: string} $row */
        return ['status' => $row->estado, 'at' => new DateTimeImmutable($row->programado_para), 'order_status' => $row->estado_pedido];
    }

    /** Mark the reminder as delivered. */
    public function markSent(NegocioId $negocioId, string $reminderId, DateTimeImmutable $now): void
    {
        $this->reminder($negocioId, $reminderId)->update(['estado' => 'enviado', 'enviado_en' => $now, 'updated_at' => $now]);
    }

    /** Mark the reminder as discarded. */
    public function markDiscarded(NegocioId $negocioId, string $reminderId, DateTimeImmutable $now): void
    {
        $this->reminder($negocioId, $reminderId)->update(['estado' => 'descartado', 'updated_at' => $now]);
    }

    /** Add one attempt and keep the error; the final one marks it as failed if it had not gone out. */
    public function recordFailure(NegocioId $negocioId, string $reminderId, string $error, bool $final, DateTimeImmutable $now): void
    {
        $this->reminder($negocioId, $reminderId)->update([
            'intentos' => DB::raw('intentos + 1'),
            'ultimo_error' => $error,
            'estado' => $final ? DB::raw("CASE WHEN estado = 'programado' THEN 'fallido' ELSE estado END") : DB::raw('estado'),
            'updated_at' => $now,
        ]);
    }

    /** Mark a delivered reminder as read. */
    public function markRead(NegocioId $negocioId, string $reminderId, DateTimeImmutable $now): bool
    {
        $updated = $this->reminder($negocioId, $reminderId)
            ->where('estado', 'enviado')
            ->update(['leido_en' => DB::raw('coalesce(leido_en, now())'), 'updated_at' => $now]);

        return $updated > 0;
    }

    /** The reminders whose moment passed and that are still waiting. */
    public function due(NegocioId $negocioId, DateTimeImmutable $now): array
    {
        return array_values(array_map('strval', DB::table('recordatorios')
            ->where('negocio_id', $negocioId->value)
            ->where('estado', 'programado')
            ->where('programado_para', '<=', $now)
            ->orderBy('programado_para')
            ->pluck('id')
            ->all()));
    }

    /** The orders, the next delivery first. */
    public function orders(NegocioId $negocioId, bool $withClosed): array
    {
        $rows = DB::table('pedidos_proveedor')
            ->where('negocio_id', $negocioId->value)
            ->when(! $withClosed, fn ($query) => $query->where('estado', SupplierOrderStatus::Scheduled->value))
            ->orderBy('fecha_entrega')
            ->orderBy('fecha_pedido')
            ->orderBy('id')
            ->get();

        return array_values($rows->map(fn (object $row): SupplierOrderDetails => $this->details($row))->all());
    }

    /** One order. */
    public function order(NegocioId $negocioId, string $orderId): ?SupplierOrderDetails
    {
        $row = DB::table('pedidos_proveedor')->where('negocio_id', $negocioId->value)->where('id', $orderId)->first();

        return $row === null ? null : $this->details($row);
    }

    /** The delivered reminders with their order. */
    public function delivered(NegocioId $negocioId, bool $onlyUnread, int $limit): array
    {
        $rows = DB::table('recordatorios as r')
            ->join('pedidos_proveedor as p', 'p.id', '=', 'r.pedido_id')
            ->where('r.negocio_id', $negocioId->value)
            ->where('r.estado', 'enviado')
            ->when($onlyUnread, fn ($query) => $query->whereNull('r.leido_en'))
            ->orderByDesc('r.enviado_en')
            ->orderByDesc('r.id')
            ->limit($limit)
            ->get(['r.id', 'r.pedido_id', 'p.proveedor', 'p.detalle', 'r.tipo', 'r.anticipacion', 'p.fecha_pedido', 'p.fecha_entrega', 'r.enviado_en', 'r.leido_en']);

        return array_values($rows->map(function (object $row): ReminderDetails {
            /** @var object{id: string, pedido_id: string, proveedor: string, detalle: string|null, tipo: string, anticipacion: string, fecha_pedido: string, fecha_entrega: string, enviado_en: string, leido_en: string|null} $row */
            return new ReminderDetails(
                $row->id,
                $row->pedido_id,
                $row->proveedor,
                $row->detalle,
                $row->tipo,
                $row->anticipacion,
                $row->tipo === 'pedido' ? $row->fecha_pedido : $row->fecha_entrega,
                CarbonImmutable::parse($row->enviado_en)->toAtomString(),
                $row->leido_en === null ? null : CarbonImmutable::parse($row->leido_en)->toAtomString(),
            );
        })->all());
    }

    /** The query of one reminder of the negocio. */
    private function reminder(NegocioId $negocioId, string $reminderId): Builder
    {
        return DB::table('recordatorios')->where('negocio_id', $negocioId->value)->where('id', $reminderId);
    }

    /** An order with its reminders. */
    private function details(object $row): SupplierOrderDetails
    {
        /** @var object{id: string, proveedor: string, detalle: string|null, fecha_pedido: string, fecha_entrega: string, estado: string, calendario_estado: string} $row */
        $reminders = DB::table('recordatorios')
            ->where('pedido_id', $row->id)
            ->orderBy('programado_para')
            ->get(['tipo', 'anticipacion', 'programado_para', 'estado'])
            ->map(function (object $reminder): array {
                /** @var object{tipo: string, anticipacion: string, programado_para: string, estado: string} $reminder */
                return [
                    'tipo' => $reminder->tipo,
                    'anticipacion' => $reminder->anticipacion,
                    'programado_para' => CarbonImmutable::parse($reminder->programado_para)->toAtomString(),
                    'estado' => $reminder->estado,
                ];
            });

        return new SupplierOrderDetails(
            $row->id,
            $row->proveedor,
            $row->detalle,
            substr($row->fecha_pedido, 0, 10),
            substr($row->fecha_entrega, 0, 10),
            $row->estado,
            array_values($reminders->all()),
            $row->calendario_estado,
        );
    }
}
