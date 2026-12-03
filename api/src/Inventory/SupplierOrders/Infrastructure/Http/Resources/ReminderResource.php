<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Inventory\SupplierOrders\Application\DTOs\ReminderDetails;

/**
 * @property-read ReminderDetails $resource
 */
final class ReminderResource extends JsonResource
{
    /** Wrap the reminder. */
    public function __construct(private readonly ReminderDetails $reminder)
    {
        parent::__construct($reminder);
    }

    /**
     * A reminder the administration got.
     *
     * @return array{id: string, pedido_id: string, proveedor: string, detalle: string|null, tipo: string, anticipacion: string, fecha: string, enviado_en: string, leido_en: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->reminder->id,
            'pedido_id' => $this->reminder->orderId,
            'proveedor' => $this->reminder->supplier,
            'detalle' => $this->reminder->detail,
            'tipo' => $this->reminder->type,
            'anticipacion' => $this->reminder->notice,
            'fecha' => $this->reminder->day,
            'enviado_en' => $this->reminder->sentAt,
            'leido_en' => $this->reminder->readAt,
        ];
    }
}
