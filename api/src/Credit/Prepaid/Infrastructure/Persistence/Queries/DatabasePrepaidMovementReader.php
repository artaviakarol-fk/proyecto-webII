<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Persistence\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Src\Credit\Prepaid\Application\Contracts\PrepaidMovementReader;
use Src\Credit\Prepaid\Application\DTOs\PrepaidMovementData;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads the movements of the balance of a cliente, joined to its row of saldos_prepago. */
final readonly class DatabasePrepaidMovementReader implements PrepaidMovementReader
{
    /** The latest movements, the newest first. */
    public function latestOf(NegocioId $negocioId, PrepaidCustomerId $customerId, int $limit): array
    {
        $rows = DB::table('movimientos_prepago as m')
            ->join('saldos_prepago as s', 's.id', '=', 'm.saldo_id')
            ->where('m.negocio_id', $negocioId->value)
            ->where('s.usuario_id', $customerId->value)
            ->orderByDesc('m.created_at')
            ->orderByDesc('m.id')
            ->limit($limit)
            ->get(['m.id', 'm.tipo', 'm.monto', 'm.venta_id', 'm.created_at']);

        return array_values($rows->map(function (object $row): PrepaidMovementData {
            /** @var object{id: string, tipo: string, monto: string, venta_id: ?string, created_at: string} $row */
            return new PrepaidMovementData(
                $row->id,
                $row->tipo,
                $row->monto,
                $row->venta_id,
                CarbonImmutable::parse($row->created_at)->toAtomString(),
            );
        })->all());
    }
}
