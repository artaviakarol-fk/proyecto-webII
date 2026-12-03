<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Application\UseCases;

use DateTimeImmutable;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarSyncQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendar;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Inventory\SupplierOrders\Application\DTOs\CalendarLinkDetails;
use Src\Inventory\SupplierOrders\Domain\Exceptions\CalendarNotSharedException;
use Src\Inventory\SupplierOrders\Domain\Exceptions\CalendarUnavailableException;
use Src\Shared\Domain\Contracts\CurrentUser;
use Src\Shared\Domain\Contracts\NegocioContext;
use Src\Shared\Domain\Contracts\TransactionRunner;
use Src\Shared\Domain\Exceptions\InvalidValueException;

/**
 * The administration connects the Google Calendar of the negocio. The calendar must already be shared with the account
 * of the system with permission to change events; that is checked with Google before it is saved. The orders that are
 * still open go to the queue, so they show up in the new calendar too.
 */
final readonly class LinkCalendar
{
    /** Longest id of a calendar. */
    private const int MAX_ID = 255;

    /** Receive the negocio, the account, the transaction, the calendars, the orders, the queue and the calendar. */
    public function __construct(
        private NegocioContext $context,
        private CurrentUser $user,
        private TransactionRunner $transaction,
        private CalendarLinks $links,
        private OrderCalendarRecords $records,
        private CalendarSyncQueue $queue,
        private OrderCalendar $calendar,
    ) {}

    /** Check the calendar with Google, save it and queue the open orders. */
    public function execute(string $calendarId, DateTimeImmutable $now): CalendarLinkDetails
    {
        $calendarId = trim($calendarId);

        if ($calendarId === '' || mb_strlen($calendarId) > self::MAX_ID || preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $calendarId) !== 1) {
            throw new InvalidValueException('supplier_orders.calendar_id_invalid');
        }

        $account = $this->calendar->serviceAccount() ?? throw CalendarUnavailableException::create();

        if (! $this->calendar->canWrite($calendarId)) {
            throw CalendarNotSharedException::create($account);
        }

        $negocioId = $this->context->current();

        $this->transaction->run(function () use ($negocioId, $calendarId, $now): void {
            $before = $this->links->calendarOf($negocioId);
            $this->links->link($negocioId, $calendarId, $this->user->id(), $now);

            // Another calendar: the events of the one before are not touched, the new one gets its own.
            if ($before !== $calendarId) {
                $this->records->forgetEvents($negocioId, $now);
            }

            foreach ($this->records->openOrders($negocioId) as $orderId) {
                $this->records->markPending($negocioId, $orderId, $now);
                $this->queue->sync($negocioId, $orderId);
            }
        });

        return new CalendarLinkDetails($calendarId, $account, true);
    }
}
