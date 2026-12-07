<?php

declare(strict_types=1);

namespace Src\Credit\Whatsapp\Infrastructure\Persistence;

use Illuminate\Support\Facades\DB;
use Src\Credit\Whatsapp\Application\Contracts\WhatsappCustomers;
use Src\Credit\Whatsapp\Application\DTOs\FiadoMovement;
use Src\Credit\Whatsapp\Application\DTOs\WhatsappCustomer;
use Src\Credit\Whatsapp\Application\Support\PhoneDigits;
use stdClass;

/** The customers with fiado, read only: the row-level security of the transaction decides which negocio they belong to. */
final readonly class DatabaseWhatsappCustomers implements WhatsappCustomers
{
    /** The active customer whose number ends with the same eight digits; two customers with it count as none. */
    public function findByPhone(string $phone): ?WhatsappCustomer
    {
        $local = PhoneDigits::local($phone);

        if (strlen($local) < 8) {
            return null;
        }

        $rows = DB::table('clientes')
            ->where('activo', true)
            ->whereNotNull('telefono')
            ->whereRaw("right(regexp_replace(telefono, '\\D', '', 'g'), 8) = ?", [$local])
            ->limit(2)
            ->get(['id', 'nombre', 'telefono', 'saldo_actual']);

        $first = $rows->first();

        return $rows->count() === 1 && $first !== null ? $this->customer($first) : null;
    }

    /** A customer by id. */
    public function find(string $customerId): ?WhatsappCustomer
    {
        $row = DB::table('clientes')->where('id', $customerId)->first(['id', 'nombre', 'telefono', 'saldo_actual']);

        return $row === null ? null : $this->customer($row);
    }

    /** The last charge or abono of the customer. */
    public function lastMovement(string $customerId): ?FiadoMovement
    {
        $row = DB::table('movimientos_fiado')
            ->where('cliente_id', $customerId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['tipo', 'monto']);

        return $row === null ? null : new FiadoMovement((string) $row->tipo, (string) $row->monto);
    }

    /** Build the customer from a row. */
    private function customer(stdClass $row): WhatsappCustomer
    {
        return new WhatsappCustomer((string) $row->id, (string) $row->nombre, $row->telefono === null ? null : (string) $row->telefono, (string) $row->saldo_actual);
    }
}
