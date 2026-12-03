<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Domain\ValueObjects;

/** The kinds of line of the prepaid ledger: a recarga and a devolución add to the balance, a compra takes from it. */
enum MovementType: string
{
    case TopUp = 'recarga';
    case Purchase = 'compra';
    case Refund = 'devolucion';
}
