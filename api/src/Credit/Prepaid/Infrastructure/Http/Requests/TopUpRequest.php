<?php

declare(strict_types=1);

namespace Src\Credit\Prepaid\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A recarga: the email of the cliente and the amount it paid in cash. */
final class TopUpRequest extends FormRequest
{
    /** The most a single recarga can load, in colones. */
    public const int MAX_AMOUNT = 500000;

    /**
     * Validation rules; whether the email is a cliente of the negocio is checked by the use case.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /** Correo de la cuenta del cliente que recarga. */
            'correo' => ['required', 'string', 'email', 'max:255'],
            /** Monto en colones que el cliente entregó en efectivo; de ₡100 a ₡500 000 por recarga. */
            'monto' => ['required', 'numeric', 'decimal:0,2', 'min:100', 'max:'.self::MAX_AMOUNT],
        ];
    }

    /** The email of the cliente. */
    public function email(): string
    {
        return $this->string('correo')->trim()->toString();
    }

    /** The amount as a decimal string. */
    public function amount(): string
    {
        return (string) $this->input('monto');
    }
}
