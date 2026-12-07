<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Persistence\Ledger;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Src\Credit\Prepaid\Domain\Contracts\PrepaidLedger;
use Src\Credit\Prepaid\Domain\Entities\PrepaidAccount;
use Src\Credit\Prepaid\Domain\ValueObjects\MovementType;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidAccountId;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCharge;
use Src\Credit\Prepaid\Domain\ValueObjects\PrepaidCustomerId;
use Src\Shared\Domain\ValueObjects\Money;
use Src\Shared\Domain\ValueObjects\NegocioId;

/**
 * Writes the prepaid movements; the trigger of movimientos_prepago moves the balance of the cliente in the same
 * statement, and the CHECK of saldos_prepago refuses a balance below zero.
 */
final readonly class DatabasePrepaidLedger implements PrepaidLedger
{
    /** Create the row of the balance at zero if the cliente never had one, then lock it and read it. */
    public function lockAccountOf(NegocioId $negocioId, PrepaidCustomerId $customerId): PrepaidAccount
    {
        DB::table('saldos_prepago')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'negocio_id' => $negocioId->value,
            'usuario_id' => $customerId->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('saldos_prepago')
            ->where('negocio_id', $negocioId->value)
            ->where('usuario_id', $customerId->value)
            ->lockForUpdate()
            ->first(['id', 'usuario_id', 'saldo']);

        return $this->account($row);
    }

    /** Lock the row of the balance with this id and read it. */
    public function lockAccount(NegocioId $negocioId, PrepaidAccountId $accountId): PrepaidAccount
    {
        $row = DB::table('saldos_prepago')
            ->where('negocio_id', $negocioId->value)
            ->where('id', $accountId->value)
            ->lockForUpdate()
            ->first(['id', 'usuario_id', 'saldo']);

        return $this->account($row);
    }

    /** The balance as the database has it; zero when the cliente has no row yet. */
    public function balanceOf(NegocioId $negocioId, PrepaidCustomerId $customerId): Money
    {
        $balance = DB::table('saldos_prepago')
            ->where('negocio_id', $negocioId->value)
            ->where('usuario_id', $customerId->value)
            ->value('saldo');

        return Money::fromDecimal(is_string($balance) ? $balance : '0');
    }

    /** Insert a recarga. */
    public function recordTopUp(NegocioId $negocioId, PrepaidAccount $account, Money $amount, string $userId, DateTimeImmutable $at): string
    {
        $id = (string) Str::uuid7();

        DB::table('movimientos_prepago')->insert([
            'id' => $id,
            'negocio_id' => $negocioId->value,
            'saldo_id' => $account->id->value,
            'tipo' => MovementType::TopUp->value,
            'monto' => $amount->toDecimal(),
            'registrado_por' => $userId,
            'created_at' => $at,
        ]);

        return $id;
    }

    /** Insert the compra of a sale. */
    public function recordPurchase(NegocioId $negocioId, PrepaidCharge $charge, string $userId): void
    {
        $this->insert($negocioId, $charge, MovementType::Purchase, $userId);
    }

    /** The compra of the sale, unless it was already given back. */
    public function pendingPurchaseOf(NegocioId $negocioId, string $saleId): ?PrepaidCharge
    {
        $movements = DB::table('movimientos_prepago')
            ->where('negocio_id', $negocioId->value)
            ->where('venta_id', $saleId)
            ->get(['tipo', 'saldo_id', 'monto']);

        $purchase = $movements->firstWhere('tipo', MovementType::Purchase->value);

        if ($purchase === null || $movements->contains('tipo', MovementType::Refund->value)) {
            return null;
        }

        return new PrepaidCharge(new PrepaidAccountId((string) $purchase->saldo_id), $saleId, Money::fromDecimal((string) $purchase->monto));
    }

    /** Insert the devolución of a compra. */
    public function recordRefund(NegocioId $negocioId, PrepaidCharge $charge, string $userId): void
    {
        $this->insert($negocioId, $charge, MovementType::Refund, $userId);
    }

    /** One movement tied to a sale. */
    private function insert(NegocioId $negocioId, PrepaidCharge $charge, MovementType $type, string $userId): void
    {
        DB::table('movimientos_prepago')->insert([
            'id' => (string) Str::uuid7(),
            'negocio_id' => $negocioId->value,
            'saldo_id' => $charge->accountId->value,
            'tipo' => $type->value,
            'monto' => $charge->amount->toDecimal(),
            'venta_id' => $charge->saleId,
            'registrado_por' => $userId,
        ]);
    }

    /** Map the locked row; it always exists, because the caller created it or read its id from a movement. */
    private function account(?object $row): PrepaidAccount
    {
        if ($row === null) {
            throw new RuntimeException('The prepaid balance is missing.');
        }

        /** @var object{id: string, usuario_id: string, saldo: string} $row */
        return new PrepaidAccount(
            new PrepaidAccountId($row->id),
            new PrepaidCustomerId($row->usuario_id),
            Money::fromDecimal($row->saldo),
        );
    }
}
