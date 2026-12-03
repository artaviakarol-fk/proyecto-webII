<?php

declare(strict_types=1);

namespace Src\Inventory\SupplierOrders\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Src\Inventory\SupplierOrders\Application\Contracts\ReminderQueue;
use Src\Inventory\SupplierOrders\Application\Contracts\Reminders;
use Src\Inventory\SupplierOrders\Application\Contracts\SupplierOrderReader;
use Src\Inventory\SupplierOrders\Domain\Contracts\SupplierOrderRepository;
use Src\Inventory\SupplierOrders\Infrastructure\Console\SweepQueueBacklogCommand;
use Src\Inventory\SupplierOrders\Infrastructure\Persistence\DatabaseSupplierOrders;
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
    ];

    /** Register the command that the scheduler runs as a safety net of the queue. */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SweepQueueBacklogCommand::class]);
        }
    }
}
