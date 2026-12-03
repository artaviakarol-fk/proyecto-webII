<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarLinks;
use Src\Inventory\SupplierOrders\Application\Contracts\CalendarSyncQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendar;
use Src\Inventory\SupplierOrders\Application\Contracts\OrderCalendarRecords;
use Src\Inventory\SupplierOrders\Application\Contracts\ReminderQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Domain\Contracts\SupplierOrderRepository;
use Src\Inventory\SupplierOrders\Infrastructure\Calendar\GoogleOrderCalendar;
use Src\Inventory\SupplierOrders\Infrastructure\Console\SweepQueueBacklogCommand;
use Src\Inventory\SupplierOrders\Infrastructure\Persistence\DatabaseOrderCalendar;
use Src\Inventory\SupplierOrders\Infrastructure\Persistence\DatabaseSupplierOrders;
use Src\Inventory\SupplierOrders\Infrastructure\Queue\QueuedCalendarSync;
use Src\Inventory\SupplierOrders\Infrastructure\Queue\QueuedReminders;

final class SupplierOrdersServiceProvider extends ServiceProvider
{
    /**
     * Ports of the module bound to their adapters.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        SupplierOrderRepository::class => DatabaseSupplierOrders::class,
        SupplierOrderReader::class => DatabaseSupplierOrders::class,
        Reminders::class => DatabaseSupplierOrders::class,
        ReminderQueue::class => QueuedReminders::class,
        CalendarLinks::class => DatabaseOrderCalendar::class,
        OrderCalendarRecords::class => DatabaseOrderCalendar::class,
        CalendarSyncQueue::class => QueuedCalendarSync::class,
        OrderCalendar::class => GoogleOrderCalendar::class,
    ];

    /** Register the command that the scheduler runs as a safety net of the queue. */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SweepQueueBacklogCommand::class]);
        }
    }
}
