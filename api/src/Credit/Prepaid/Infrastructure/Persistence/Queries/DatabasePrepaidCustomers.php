<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Persistence\Queries;

use Illuminate\Support\Facades\DB;
use Src\Credit\Prepaid\Application\Contracts\PrepaidCustomers;
use Src\Credit\Prepaid\Application\DTOs\PrepaidCustomer;
use Src\Identity\Users\Domain\ValueObjects\Role;
use Src\Shared\Domain\ValueObjects\NegocioId;

/** Reads the clientes from the accounts; users has no row-level security, so the negocio is always filtered here. */
final readonly class DatabasePrepaidCustomers implements PrepaidCustomers
{
    /** The active account with the cliente role and this email in the negocio; the email is compared without case. */
    public function findActiveByEmail(NegocioId $negocioId, string $email): ?PrepaidCustomer
    {
        $row = DB::table('users')
            ->where('negocio_id', $negocioId->value)
            ->where('rol', Role::Cliente->value)
            ->where('activo', true)
            ->whereRaw('lower(correo) = ?', [mb_strtolower(trim($email))])
            ->first(['id', 'nombre', 'correo']);

        if ($row === null) {
            return null;
        }

        /** @var object{id: string, nombre: string, correo: string} $row */
        return new PrepaidCustomer($row->id, $row->nombre, $row->correo);
    }
}
