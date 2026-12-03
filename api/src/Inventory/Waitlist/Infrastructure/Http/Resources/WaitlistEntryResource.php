<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Src\Inventory\Waitlist\Application\DTOs\WaitlistEntryDetails;

/**
 * @property-read WaitlistEntryDetails $resource
 */
final class WaitlistEntryResource extends JsonResource
{
    /** Wrap the place in the line. */
    public function __construct(private readonly WaitlistEntryDetails $entry)
    {
        parent::__construct($entry);
    }

    /**
     * The place: `estado` is en_espera (with its `posicion`, 1 is next), ofrecida (the units are already in the
     * purchase of the cliente until `oferta_expira_en`), atendida, vencida or cancelada.
     *
     * @return array{id: string, producto: array{id: string, nombre: string}, cantidad: int, estado: string, posicion: int|null, cantidad_ofrecida: int|null, oferta_expira_en: string|null, fecha: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->entry->id,
            'producto' => ['id' => $this->entry->productId, 'nombre' => $this->entry->productName],
            'cantidad' => $this->entry->quantity,
            'estado' => $this->entry->status,
            'posicion' => $this->entry->position,
            'cantidad_ofrecida' => $this->entry->offeredQuantity,
            'oferta_expira_en' => $this->entry->offerExpiresAt,
            'fecha' => $this->entry->joinedAt,
        ];
    }
}
