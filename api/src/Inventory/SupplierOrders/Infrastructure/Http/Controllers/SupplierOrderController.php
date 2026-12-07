<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Src\Inventory\SupplierOrders\Application\UseCases\CloseSupplierOrder;
use Src\Inventory\SupplierOrders\Application\UseCases\ListReminders;
use Src\Inventory\SupplierOrders\Application\UseCases\ListSupplierOrders;
use Src\Inventory\SupplierOrders\Application\UseCases\MarkReminderRead;
use Src\Inventory\SupplierOrders\Application\UseCases\ScheduleSupplierOrder;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Requests\ScheduleSupplierOrderRequest;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Resources\ReminderResource;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Resources\SupplierOrderResource;

final readonly class SupplierOrderController
{
    /** The scheduled orders, the next delivery first; `todos=1` adds the received and cancelled ones. */
    public function index(Request $request, ListSupplierOrders $list): AnonymousResourceCollection
    {
        return SupplierOrderResource::collection($list->execute($request->boolean('todos')));
    }

    /**
     * Schedule an order to a supplier.
     *
     * The system reminds the administration the day before and the same day, at 7 a. m., both for ordering and for
     * the delivery; each reminder is a job in the queue. The system never places the order itself.
     */
    public function store(ScheduleSupplierOrderRequest $request, ScheduleSupplierOrder $schedule): JsonResponse
    {
        $order = $schedule->execute(
            $request->string('proveedor')->toString(),
            $request->filled('detalle') ? $request->string('detalle')->toString() : null,
            $request->string('fecha_pedido')->toString(),
            $request->string('fecha_entrega')->toString(),
            now()->toDateTimeImmutable(),
        );

        return new SupplierOrderResource($order)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** The delivery arrived; the reminders that have not gone out are discarded. */
    public function receive(string $pedido, CloseSupplierOrder $close): SupplierOrderResource
    {
        return new SupplierOrderResource($close->execute(mb_strtolower($pedido), true, now()->toDateTimeImmutable()));
    }

    /** The order will not be placed; the reminders that have not gone out are discarded. */
    public function cancel(string $pedido, CloseSupplierOrder $close): SupplierOrderResource
    {
        return new SupplierOrderResource($close->execute(mb_strtolower($pedido), false, now()->toDateTimeImmutable()));
    }

    /** The reminders that went out, the newest first; `no_leidos=1` keeps only the new ones. */
    public function reminders(Request $request, ListReminders $list): AnonymousResourceCollection
    {
        return ReminderResource::collection($list->execute($request->boolean('no_leidos')));
    }

    /** Mark a reminder as read. */
    public function read(string $recordatorio, MarkReminderRead $read): Response
    {
        $read->execute(mb_strtolower($recordatorio), now()->toDateTimeImmutable());

        return response()->noContent();
    }
}
