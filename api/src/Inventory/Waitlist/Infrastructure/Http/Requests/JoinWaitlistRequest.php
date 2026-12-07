<?php

declare(strict_types=1);

namespace Src\Inventory\Waitlist\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Src\Inventory\Waitlist\Domain\Entities\WaitlistEntry;

/** The product the cliente waits for and how many units it wants. */
final class JoinWaitlistRequest extends FormRequest
{
    /**
     * Validation rules; whether the product is sold out is checked by the use case.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /** Producto agotado que el cliente espera. */
            'producto_id' => ['required', 'uuid'],
            /** Unidades que quiere; si llegan menos, se le ofrecen las que haya. De 1 a 100, 1 si no se indica. */
            'cantidad' => ['sometimes', 'integer', 'min:1', 'max:'.WaitlistEntry::MAX_QUANTITY],
        ];
    }

    /** The product, in lowercase as the identifiers are stored. */
    public function productId(): string
    {
        return mb_strtolower($this->string('producto_id')->toString());
    }

    /** The units asked for; one when none. */
    public function quantity(): int
    {
        return $this->integer('cantidad', 1);
    }
}
