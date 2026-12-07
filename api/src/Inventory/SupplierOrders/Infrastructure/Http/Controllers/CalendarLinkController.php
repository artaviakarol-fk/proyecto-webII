<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure\Http\Controllers;

use Illuminate\Http\Response;
use Src\Inventory\SupplierOrders\Application\UseCases\GetCalendarLink;
use Src\Inventory\SupplierOrders\Application\UseCases\LinkCalendar;
use Src\Inventory\SupplierOrders\Application\UseCases\UnlinkCalendar;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Requests\LinkCalendarRequest;
use Src\Inventory\SupplierOrders\Infrastructure\Http\Resources\CalendarLinkResource;

final readonly class CalendarLinkController
{
    /** The Google Calendar of the negocio and the account of the system it must be shared with. */
    public function show(GetCalendarLink $get): CalendarLinkResource
    {
        return new CalendarLinkResource($get->execute());
    }

    /**
     * Connect the Google Calendar of the negocio.
     *
     * First the calendar is shared with `cuenta_servicio` with the permission "Hacer cambios en los eventos"; Google is
     * asked before saving, so a calendar that is not shared gets a 422. The open orders go to the queue and show up in
     * the calendar a moment later.
     */
    public function update(LinkCalendarRequest $request, LinkCalendar $link): CalendarLinkResource
    {
        return new CalendarLinkResource($link->execute($request->string('calendario_id')->toString(), now()->toDateTimeImmutable()));
    }

    /** Disconnect the calendar. The events already written stay in Google; the system stops writing there. */
    public function destroy(UnlinkCalendar $unlink): Response
    {
        $unlink->execute(now()->toDateTimeImmutable());

        return response()->noContent();
    }
}
