<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Domain\ValueObjects;

/** Where a cliente stands in the line of a product. */
enum WaitlistStatus: string
{
    /** Waiting for units to arrive. */
    case Waiting = 'en_espera';
    /** Units arrived and are held for the cliente for a limited time. */
    case Offered = 'ofrecida';
    /** The cliente paid what was held. */
    case Served = 'atendida';
    /** The cliente did not pay in time; the units went to the next one. */
    case Expired = 'vencida';
    /** The cliente left the line. */
    case Cancelled = 'cancelada';
}
