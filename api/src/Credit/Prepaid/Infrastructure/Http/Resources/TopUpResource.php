<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Credit\Prepaid\Application\DTOs\TopUpReceipt;

/**
 * @property-read TopUpReceipt $resource
 */
final class TopUpResource extends JsonResource
{
    /** Wrap the recarga. */
    public function __construct(private readonly TopUpReceipt $receipt)
    {
        parent::__construct($receipt);
    }

    /**
     * The recarga with the cliente, the balance it had and the balance it has now.
     *
     * @return array{id: string, cliente: array{id: string, nombre: string, correo: string}, monto: float, saldo_anterior: float, saldo: float, fecha: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->receipt->id,
            'cliente' => [
                'id' => $this->receipt->customer->id,
                'nombre' => $this->receipt->customer->name,
                'correo' => $this->receipt->customer->email,
            ],
            'monto' => (float) $this->receipt->amount,
            'saldo_anterior' => (float) $this->receipt->balanceBefore,
            'saldo' => (float) $this->receipt->balanceAfter,
            'fecha' => $this->receipt->receivedAt,
        ];
    }
}
