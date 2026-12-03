<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Credit\Prepaid\Application\DTOs\PrepaidMovementData;
use Src\Credit\Prepaid\Application\DTOs\PrepaidStatement;

/**
 * @property-read PrepaidStatement $resource
 */
final class PrepaidStatementResource extends JsonResource
{
    /** Wrap the statement. */
    public function __construct(private readonly PrepaidStatement $statement)
    {
        parent::__construct($statement);
    }

    /**
     * The balance and the latest movements, the newest first. `tipo` is recarga, compra or devolucion.
     *
     * @return array{saldo: float, movimientos: list<array{id: string, tipo: string, monto: float, venta_id: string|null, fecha: string}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'saldo' => (float) $this->statement->balance,
            /** @var list<array{id: string, tipo: string, monto: float, venta_id: string|null, fecha: string}> */
            'movimientos' => array_map(fn (PrepaidMovementData $movement): array => [
                'id' => $movement->id,
                'tipo' => $movement->type,
                'monto' => (float) $movement->amount,
                'venta_id' => $movement->saleId,
                'fecha' => $movement->createdAt,
            ], $this->statement->movements),
        ];
    }
}
