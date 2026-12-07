<?php

declare(strict_types=1);

namespace Src\Sales\Purchases\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Credit\Prepaid\Application\DTOs\PrepaidPayment;

/**
 * @property-read PrepaidPayment $resource
 */
final class PrepaidPurchaseResource extends JsonResource
{
    /** Wrap the purchase paid with the balance. */
    public function __construct(private readonly PrepaidPayment $payment)
    {
        parent::__construct($payment);
    }

    /**
     * The sale, already paid, with what it cost and the balance that remains.
     *
     * @return array{venta_id: string, estado: string, metodo_pago: string, total: float, saldo_restante: float}
     */
    public function toArray(Request $request): array
    {
        return [
            'venta_id' => $this->payment->saleId,
            'estado' => 'cobrada',
            'metodo_pago' => 'saldo',
            'total' => (float) $this->payment->total,
            'saldo_restante' => (float) $this->payment->balanceAfter,
        ];
    }
}
