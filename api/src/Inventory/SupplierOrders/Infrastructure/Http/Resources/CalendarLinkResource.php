<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Inventory\SupplierOrders\Application\DTOs\CalendarLinkDetails;

/**
 * @property-read CalendarLinkDetails $resource
 */
final class CalendarLinkResource extends JsonResource
{
    /** Wrap the calendar of the negocio. */
    public function __construct(private readonly CalendarLinkDetails $link)
    {
        parent::__construct($link);
    }

    /**
     * The connected calendar (null if none), the account it must be shared with, and whether this server has Google
     * Calendar set up.
     *
     * @return array{calendario_id: string|null, cuenta_servicio: string|null, disponible: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'calendario_id' => $this->link->calendarId,
            'cuenta_servicio' => $this->link->serviceAccount,
            'disponible' => $this->link->available,
        ];
    }
}
