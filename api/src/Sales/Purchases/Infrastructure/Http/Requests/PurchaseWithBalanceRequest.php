<?php

declare(strict_types=1);

namespace Src\Sales\Purchases\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A purchase paid with the prepaid balance needs nothing else, except the id number of the buyer for liquor. */
final class PurchaseWithBalanceRequest extends FormRequest
{
    /**
     * Validation rules for the purchase.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /** Cédula de quien compra; obligatoria si lo reservado incluye licor. */
            'cedula_comprador' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\s-]+$/'],
        ];
    }

    /** The id number of the buyer, or none. */
    public function buyerIdNumber(): ?string
    {
        $idNumber = $this->input('cedula_comprador');

        return is_string($idNumber) && trim($idNumber) !== '' ? $idNumber : null;
    }
}
