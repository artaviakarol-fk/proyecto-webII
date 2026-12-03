<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The Google Calendar to connect: its "ID del calendario", from "Integrar el calendario" in its settings. */
final class LinkCalendarRequest extends FormRequest
{
    /**
     * The id of the calendar; it must already be shared with the account of the system.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /** Por ejemplo f92635...@group.calendar.google.com, o el correo de Gmail para el calendario principal. */
            'calendario_id' => ['required', 'string', 'max:255'],
        ];
    }
}
