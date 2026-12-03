<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendar;
use Src\Inventory\SupplierOrders\Application\DTOs\CalendarLinkDetails;
use Src\Shared\Domain\Contracts\NegocioContext;

/** The Google Calendar of the negocio and the account it must be shared with. */
final readonly class GetCalendarLink
{
    /** Receive the negocio, the calendars of the negocios and the calendar. */
    public function __construct(
        private NegocioContext $context,
        private CalendarLinks $links,
        private OrderCalendar $calendar,
    ) {}

    /** Answer the connected calendar, if any. */
    public function execute(): CalendarLinkDetails
    {
        $account = $this->calendar->serviceAccount();

        return new CalendarLinkDetails($this->links->calendarOf($this->context->current()), $account, $account !== null);
    }
}
