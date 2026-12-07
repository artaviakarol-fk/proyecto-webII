<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Inventory\SupplierOrders\Domain\Entities\SupplierOrder;

/** An order to a supplier: who, what, the day to order and the day of the delivery. */
final class ScheduleSupplierOrderRequest extends FormRequest
{
    /**
     * Validation rules; the order of the dates is checked by the domain.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /** Proveedor, por ejemplo "Dos Pinos". */
            'proveedor' => ['required', 'string', 'max:'.SupplierOrder::MAX_SUPPLIER],
            /** Qué se va a pedir (opcional). */
            'detalle' => ['nullable', 'string', 'max:'.SupplierOrder::MAX_DETAIL],
            /** Día en que hay que hacer el pedido (AAAA-MM-DD), de hoy en adelante. */
            'fecha_pedido' => ['required', 'date_format:Y-m-d'],
            /** Día en que llega la entrega (AAAA-MM-DD), el mismo día del pedido o después. */
            'fecha_entrega' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
