<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Inventory\SupplierOrders\Application\DTOs\SupplierOrderDetails;

/**
 * @property-read SupplierOrderDetails $resource
 */
final class SupplierOrderResource extends JsonResource
{
    /** Wrap the order. */
    public function __construct(private readonly SupplierOrderDetails $order)
    {
        parent::__construct($order);
    }

    /**
     * The order and its reminders: `tipo` is pedido or entrega, `anticipacion` dia_antes or mismo_dia, and `estado`
     * programado, enviado, descartado or fallido.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->order->id,
            'proveedor' => $this->order->supplier,
            'detalle' => $this->order->detail,
            'fecha_pedido' => $this->order->orderDate,
            'fecha_entrega' => $this->order->deliveryDate,
            /** programado, recibido o cancelado. */
            'estado' => $this->order->status,
            /** @var list<array{tipo: string, anticipacion: string, programado_para: string, estado: string}> */
            'recordatorios' => $this->order->reminders,
            /** sin_calendario, pendiente (espera la cola), sincronizado o fallido: cómo va en el Google Calendar del negocio. */
            'calendario' => $this->order->calendar,
        ];
    }
}
